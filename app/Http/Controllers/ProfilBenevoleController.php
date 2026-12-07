<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfilBenevoleController extends Controller
{
    // Les 6 combinaisons autorisées par la table disponibilite
    private const PERIODES = ['JOURNEE' => 'En journée', 'SOIREE' => 'En soirée'];
    private const JOURS = ['SEMAINE' => 'En semaine', 'WEEKEND' => 'Le week-end', 'VACANCES' => 'Pendant les vacances'];

    public function edit(Request $request): View
    {
        $benevole = $request->user()->benevole;

        $lieu = $benevole->idlieu
            ? DB::table('lieu')->where('idlieu', $benevole->idlieu)->first()
            : null;

        $disponibilites = DB::table('disponibilite')
            ->where('idbenevole', $benevole->idbenevole)
            ->get()
            ->map(fn ($d) => $d->periode . '_' . $d->jours)
            ->all();

        return view('benevole.profil', [
            'compte' => $request->user(),
            'benevole' => $benevole,
            'lieu' => $lieu,
            'domaines' => DB::table('domaine')->orderBy('libelle')->get(),
            'activites' => DB::table('type_activite')->orderBy('libelle')->get(),
            'domainesChoisis' => DB::table('preferer_domaine')->where('idbenevole', $benevole->idbenevole)->pluck('codedomaine')->all(),
            'activitesChoisies' => DB::table('preferer_activite')->where('idbenevole', $benevole->idbenevole)->pluck('codeactivite')->all(),
            'disponibilites' => $disponibilites,
            'periodes' => self::PERIODES,
            'jours' => self::JOURS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $benevole = $request->user()->benevole;

        // Téléphone saisi avec des espaces ou des points : on ne garde que les chiffres
        $telephone = preg_replace('/\D/', '', (string) $request->input('telephone'));
        $request->merge(['telephone' => $telephone === '' ? null : $telephone]);

        $combinaisons = [];
        foreach (array_keys(self::PERIODES) as $periode) {
            foreach (array_keys(self::JOURS) as $jours) {
                $combinaisons[] = $periode . '_' . $jours;
            }
        }

        $donnees = $request->validate([
            'photo' => ['nullable', 'image', 'mimes:jpeg,png', 'max:2048'],
            'telephone' => ['nullable', 'regex:/^0[1-9][0-9]{8}$/'],
            'presentation' => ['nullable', 'string', 'max:2000'],
            'motivation' => ['nullable', 'string', 'max:2000'],
            'ville' => ['nullable', 'required_with:codepostal', 'string', 'max:255'],
            'codepostal' => ['nullable', 'required_with:ville', 'regex:/^[0-9]{5}$/'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'domaines' => ['nullable', 'array'],
            'domaines.*' => [Rule::exists('domaine', 'codedomaine')],
            'activites' => ['nullable', 'array'],
            'activites.*' => [Rule::exists('type_activite', 'codeactivite')],
            'disponibilites' => ['nullable', 'array'],
            'disponibilites.*' => [Rule::in($combinaisons)],
            'disponible' => ['nullable', 'boolean'],
        ], [
            'photo.image' => 'La photo doit être une image.',
            'photo.mimes' => 'La photo doit être au format JPEG ou PNG.',
            'photo.max' => 'La photo ne doit pas dépasser 2 Mo.',
            'telephone.regex' => 'Le numéro de téléphone doit contenir 10 chiffres et commencer par 0.',
            'presentation.max' => '« Quelques mots sur vous » ne doit pas dépasser 2000 caractères.',
            'motivation.max' => 'Vos motivations ne doivent pas dépasser 2000 caractères.',
            'ville.required_with' => 'Choisissez une ville dans la liste proposée.',
            'codepostal.required_with' => 'Choisissez une ville dans la liste proposée.',
            'codepostal.regex' => 'Le code postal doit contenir 5 chiffres.',
            '*.exists' => 'Un des choix proposés n\'est pas valide.',
            '*.in' => 'Un des choix proposés n\'est pas valide.',
        ]);

        DB::transaction(function () use ($request, $benevole, $donnees) {
            $champs = [
                'telephone' => $donnees['telephone'] ?? null,
                'presentation' => $donnees['presentation'] ?? null,
                'motivation' => $donnees['motivation'] ?? null,
                'diponible' => $request->boolean('disponible'),
            ];

            if ($request->hasFile('photo')) {
                $champs['photo'] = $request->file('photo')->store('photos', 'public');
            }

            if (! empty($donnees['ville'])) {
                $champs['idlieu'] = $this->trouverOuCreerLieu($donnees);
            }

            $anciennePhoto = $benevole->photo;
            $benevole->update($champs);

            if (isset($champs['photo']) && $anciennePhoto) {
                Storage::disk('public')->delete($anciennePhoto);
            }

            // Envies : on remplace les anciens choix par les nouveaux
            DB::table('preferer_domaine')->where('idbenevole', $benevole->idbenevole)->delete();
            foreach ($donnees['domaines'] ?? [] as $code) {
                DB::table('preferer_domaine')->insert(['idbenevole' => $benevole->idbenevole, 'codedomaine' => $code]);
            }

            DB::table('preferer_activite')->where('idbenevole', $benevole->idbenevole)->delete();
            foreach ($donnees['activites'] ?? [] as $code) {
                DB::table('preferer_activite')->insert(['idbenevole' => $benevole->idbenevole, 'codeactivite' => $code]);
            }

            // Disponibilités : une ligne par case cochée
            DB::table('disponibilite')->where('idbenevole', $benevole->idbenevole)->delete();
            foreach ($donnees['disponibilites'] ?? [] as $choix) {
                [$periode, $jours] = explode('_', $choix);
                DB::table('disponibilite')->insert([
                    'idbenevole' => $benevole->idbenevole,
                    'periode' => $periode,
                    'jours' => $jours,
                ]);
            }
        });

        return redirect()->route('benevole.profil')->with('status', 'Votre profil a été enregistré.');
    }

    // On ne garde que la commune (pas la rue) et des coordonnées arrondies à environ 1 km.
    // Un lieu peut être partagé avec d'autres bénévoles ou des associations : on ne le modifie jamais.
    private function trouverOuCreerLieu(array $donnees): int
    {
        $ville = trim($donnees['ville']);
        $codepostal = $donnees['codepostal'];

        $existant = DB::table('lieu')
            ->where('codepostal', $codepostal)
            ->whereRaw('LOWER(ville) = ?', [mb_strtolower($ville)])
            ->value('idlieu');

        if ($existant) {
            return $existant;
        }

        $latitude = isset($donnees['latitude']) ? round((float) $donnees['latitude'], 2) : null;
        $longitude = isset($donnees['longitude']) ? round((float) $donnees['longitude'], 2) : null;
        if ($latitude === null || $longitude === null) {
            $latitude = $longitude = null;
        }

        return DB::table('lieu')->insertGetId([
            'ville' => $ville,
            'codepostal' => $codepostal,
            'departement' => $this->departement($codepostal),
            'latitude' => $latitude,
            'longitude' => $longitude,
        ], 'idlieu');
    }

    private function departement(string $codepostal): string
    {
        if (str_starts_with($codepostal, '97')) {
            return substr($codepostal, 0, 3);
        }

        if (str_starts_with($codepostal, '20')) {
            return (int) $codepostal < 20200 ? '2A' : '2B';
        }

        return substr($codepostal, 0, 2);
    }
}
