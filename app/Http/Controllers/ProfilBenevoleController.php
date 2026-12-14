<?php

namespace App\Http\Controllers;

use App\Models\Benevole;
use App\Models\Compte;
use App\Models\Disponibilite;
use App\Services\CompletionProfil;
use App\Support\Binaire;
use App\Support\ImagePublique;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ProfilBenevoleController extends Controller
{
    public function edit(Request $request, CompletionProfil $completion): View
    {
        $benevole = $request->user()->benevole;
        $benevole->load('lieu', 'domaines', 'activites', 'disponibilites');

        return view('benevole.profil', [
            'compte' => $request->user(), 'benevole' => $benevole, 'lieu' => $benevole->lieu,
            'completion' => $completion->calculer($benevole),
            'domaines' => DB::table('domaine')->orderBy('libelle')->get(),
            'activites' => DB::table('type_activite')->orderBy('libelle')->get(),
            'domainesChoisis' => $benevole->domaines->pluck('codedomaine')->all(),
            'activitesChoisies' => $benevole->activites->pluck('codeactivite')->all(),
            'disponibilites' => $benevole->disponibilites->map(fn ($d) => $d->periode.'_'.$d->jours)->all(),
            'periodes' => Disponibilite::PERIODES, 'jours' => Disponibilite::JOURS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $telephone = preg_replace('/\D/', '', (string) $request->input('telephone'));
        // Une sélection vide doit rester vide après une erreur de validation.
        $request->merge(['telephone' => $telephone === '' ? null : $telephone,
            'domaines' => $request->input('domaines', []), 'activites' => $request->input('activites', []),
            'disponibilites' => $request->input('disponibilites', [])]);
        $combinaisons = [];
        foreach (array_keys(Disponibilite::PERIODES) as $periode) {
            foreach (array_keys(Disponibilite::JOURS) as $jours) {
                $combinaisons[] = $periode.'_'.$jours;
            }
        }
        // Upload refusé par PHP (taille, etc.) : le fichier arrive invalide. Champ nullable,
        // il serait sinon ignoré silencieusement — on signale une erreur claire à la place.
        $fichierPhoto = $request->file('photo');
        if ($fichierPhoto !== null && ! $fichierPhoto->isValid()) {
            throw ValidationException::withMessages(['photo' => 'La photo n’a pas pu être envoyée ('.$fichierPhoto->getErrorMessage().'). Choisissez un JPEG ou PNG plus léger.']);
        }
        $donnees = $request->validate([
            'photo' => ['nullable', 'image', 'mimes:jpeg,png', 'max:5120'],
            'supprimer_photo' => ['nullable', 'boolean'],
            'telephone' => ['nullable', 'regex:/^0[1-9][0-9]{8}$/'],
            'presentation' => ['nullable', 'string', 'max:2000'],
            'motivation' => ['nullable', 'string', 'max:2000'],
            'rue' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'required_with:codepostal,rue,latitude,longitude', 'string', 'max:255'],
            'codepostal' => ['nullable', 'required_with:ville,rue,latitude,longitude', 'regex:/^[0-9]{5}$/'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
            'domaines' => ['nullable', 'array', 'max:100'],
            'domaines.*' => ['string', Rule::exists('domaine', 'codedomaine')],
            'activites' => ['nullable', 'array', 'max:100'],
            'activites.*' => ['string', Rule::exists('type_activite', 'codeactivite')],
            'disponibilites' => ['nullable', 'array', 'max:6'],
            'disponibilites.*' => ['string', Rule::in($combinaisons)],
            'disponible' => ['nullable', 'boolean'],
        ], [
            'photo.image' => 'La photo doit être une image.', 'photo.mimes' => 'La photo doit être au format JPEG ou PNG.',
            'photo.max' => 'La photo ne doit pas dépasser 5 Mo.',
            'telephone.regex' => 'Le numéro de téléphone doit contenir 10 chiffres et commencer par 0.',
            'presentation.max' => '« Quelques mots sur vous » ne doit pas dépasser 2000 caractères.',
            'motivation.max' => 'Vos motivations ne doivent pas dépasser 2000 caractères.',
            'ville.required_with' => 'Renseignez la ville de votre adresse.',
            'codepostal.required_with' => 'Renseignez le code postal de votre adresse.',
            'codepostal.regex' => 'Le code postal doit contenir 5 chiffres.',
            'latitude.required_with' => 'Sélectionnez à nouveau une adresse pour renseigner les deux coordonnées.',
            'longitude.required_with' => 'Sélectionnez à nouveau une adresse pour renseigner les deux coordonnées.',
            '*.exists' => 'Un des choix proposés n’est pas valide.', '*.in' => 'Un des choix proposés n’est pas valide.',
        ]);

        // La photo est aussi écrite en base (benevole.photo_contenu) : la base partagée suffit
        // alors à l'afficher sur tous les postes, sans le dossier storage (gitignored).
        $photoContenu = null;
        $photoMime = null;
        $chemin = null;
        if ($request->hasFile('photo')) {
            $photoContenu = file_get_contents($fichierPhoto->getRealPath());
            $photoMime = $fichierPhoto->getMimeType();
            $chemin = $fichierPhoto->store('photos', 'public');
            abort_if($chemin === false, 500, 'La photo n’a pas pu être enregistrée.');
        }
        $telephoneModifie = false;
        $photoModifiee = false;
        try {
            DB::transaction(function () use ($request, $donnees, $chemin, $photoContenu, $photoMime, &$telephoneModifie, &$photoModifiee) {
                // Même ordre de verrous que la gestion des comptes : compte, puis profil.
                $compte = Compte::lockForUpdate()->findOrFail($request->user()->idcompte);
                abort_unless($compte->peutAcceder('benevole'), 403);
                $benevole = $compte->benevole()->lockForUpdate()->firstOrFail();
                $anciennePhoto = $benevole->photo;
                $telephoneModifie = ($benevole->telephone ?? null) !== ($donnees['telephone'] ?? null);
                $champs = [
                    'telephone' => $donnees['telephone'] ?? null, 'presentation' => $donnees['presentation'] ?? null,
                    'motivation' => $donnees['motivation'] ?? null, 'diponible' => $request->boolean('disponible'),
                    'idlieu' => $this->lieuDuProfil($benevole, $donnees),
                ];
                if ($chemin !== null || $request->boolean('supprimer_photo')) {
                    $champs['photo'] = $chemin;
                    // Colonne bytea : les octets bruts doivent être encodés en hex sur PostgreSQL.
                    $champs['photo_contenu'] = Binaire::pourColonneBinaire($photoContenu);
                    $champs['photo_mime'] = $photoMime;
                }
                $benevole->update($champs);
                $benevole->domaines()->sync(array_values(array_unique($donnees['domaines'] ?? [])));
                $benevole->activites()->sync(array_values(array_unique($donnees['activites'] ?? [])));
                DB::table('disponibilite')->where('idbenevole', $benevole->idbenevole)->delete();
                foreach (array_unique($donnees['disponibilites'] ?? []) as $choix) {
                    [$periode, $jours] = explode('_', $choix);
                    DB::table('disponibilite')->insert(['idbenevole' => $benevole->idbenevole, 'periode' => $periode, 'jours' => $jours]);
                }
                if (array_key_exists('photo', $champs)) {
                    $photoModifiee = $anciennePhoto !== $chemin;
                    if ($photoModifiee) {
                        DB::afterCommit(fn () => $this->nettoyerPhoto($anciennePhoto));
                    }
                }
            });
        } catch (Throwable $erreur) {
            if ($chemin) {
                $this->nettoyerPhoto($chemin);
            }
            throw $erreur;
        }

        // E-mail informatif de modification de profil (désactivable dans les paramètres du compte).
        $champModifies = [];
        if ($telephoneModifie) {
            $champModifies[] = 'téléphone';
        }
        if ($photoModifiee) {
            $champModifies[] = 'photo';
        }
        try {
            $request->user()->notify(new \App\Notifications\ProfilModifie($request->user()->prenom, $champModifies));
        } catch (Throwable $e) {
            Log::warning('Notification de modification de profil non envoyée.', ['compte' => $request->user()->idcompte]);
        }

        return redirect()->route('benevole.profil')->with('status', 'Votre profil a été enregistré.');
    }

    private function nettoyerPhoto(?string $chemin): void
    {
        if (! $chemin || ! str_starts_with($chemin, 'photos/') || ! ImagePublique::cheminValide($chemin)) {
            return;
        }
        try {
            if (! Benevole::where('photo', $chemin)->exists()) {
                Storage::disk('public')->delete($chemin);
            }
        } catch (Throwable $erreur) {
            Log::warning('Nettoyage d’une ancienne photo impossible.', ['exception' => $erreur::class]);
        }
    }

    private function lieuDuProfil(Benevole $benevole, array $donnees): ?int
    {
        if (empty($donnees['ville'])) {
            return null;
        }
        $valeurs = ['adresse_benevole_privee' => true, 'ville' => trim($donnees['ville']), 'codepostal' => $donnees['codepostal'],
            'rue' => filled($donnees['rue'] ?? null) ? trim($donnees['rue']) : null,
            'departement' => $this->departement($donnees['codepostal']),
            'latitude' => isset($donnees['latitude']) ? round((float) $donnees['latitude'], 6) : null,
            'longitude' => isset($donnees['longitude']) ? round((float) $donnees['longitude'], 6) : null];
        $ancien = $benevole->lieu;
        // Réutiliser seulement son propre lieu inchangé. Ne jamais modifier un lieu partagé.
        if ($ancien && collect($valeurs)->every(function ($valeur, $cle) use ($ancien) {
            if (in_array($cle, ['latitude', 'longitude'], true)) {
                return $valeur === null ? $ancien->$cle === null : $ancien->$cle !== null && (float) $ancien->$cle === $valeur;
            }

            return (string) $ancien->$cle === (string) $valeur;
        })) {
            return $ancien->idlieu;
        }

        return DB::table('lieu')->insertGetId($valeurs, 'idlieu');
    }

    private function departement(string $codepostal): string
    {
        if (str_starts_with($codepostal, '97') || str_starts_with($codepostal, '98')) {
            return substr($codepostal, 0, 3);
        }
        if (str_starts_with($codepostal, '20')) {
            return (int) $codepostal < 20200 ? '2A' : '2B';
        }

        return substr($codepostal, 0, 2);
    }
}
