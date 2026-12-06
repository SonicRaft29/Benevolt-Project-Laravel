<?php

namespace App\Http\Controllers;

use App\Models\Mission;
use App\Models\Domaine;
use App\Models\TypeActivite;
use App\Models\AdhesionMembre;
use App\Models\Association;
use App\Models\Lieu;
use App\Models\OffreMission;
use App\Models\Engagement;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class MissionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->only(['mesMissions', 'create', 'store', 'edit', 'update', 'destroy']);
    }

    public function index(Request $request)
{
    $request->validate([
        'recherche' => ['nullable', 'string', 'max:200'],
        'ville' => ['nullable', 'string', 'max:255'],
        'rayon' => ['nullable', 'integer', 'min:1', 'max:500'],
        'activite' => ['nullable', 'string', 'max:40'],
        'modalite' => ['nullable', 'string', Rule::in(['PRESENTIEL', 'DISTANCE'])],
    ], [
        'recherche.string' => 'La recherche doit être un texte.',
        'recherche.max' => 'La recherche ne doit pas dépasser 200 caractères.',
    ]);

    $recherche = $request->input('recherche');

    $query = Mission::with(['association.domaine', 'association.lieu', 'offres.lieu'])
        ->where('statut', 'PUBLIEE')
        ->rechercher($recherche);

    $lieuReference = null;
    $rayon = $request->filled('rayon') ? (int) $request->input('rayon') : null;

    // Recherche par ville / code postal et rayon (formule de Haversine)
    if ($request->filled('ville')) {
        $villeBrute = trim($request->input('ville'));
            $villeNorm = strtr(mb_strtolower($villeBrute), [
                'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
                'à' => 'a', 'â' => 'a', 'ä' => 'a',
                'î' => 'i', 'ï' => 'i',
                'ô' => 'o', 'ö' => 'o',
                'ù' => 'u', 'û' => 'u', 'ü' => 'u',
                'ç' => 'c',
            ]);

        if ($rayon !== null) {
            // Recherche les coordonnées GPS de la ville de référence dans la table lieu
            $lieuReference = Lieu::whereNotNull('latitude')
                    ->whereNotNull('longitude')
                    ->where(function ($q) use ($villeNorm, $villeBrute) {
                        $q->whereRaw(
                            "translate(lower(ville), 'éèêëàâäîïôöùûüç', 'eeeeaaaiioouuuc') LIKE ?",
                            ['%' . $villeNorm . '%']
                        )->orWhereRaw('TRIM(codepostal) = ?', [$villeBrute]);
                    })
                    ->orderByRaw(
                        "CASE WHEN translate(lower(ville), 'éèêëàâäîïôöùûüç', 'eeeeaaaiioouuuc') = ? THEN 0 ELSE 1 END",
                        [$villeNorm]
                    )
                    ->first();
            }
    
            // 2. Condition réutilisable sur la table lieu
            $filtreLieu = function ($q) use ($villeNorm, $villeBrute, $lieuReference, $rayon) {
                if ($lieuReference && $rayon !== null) {
                    $lat = (float) $lieuReference->latitude;
                    $lng = (float) $lieuReference->longitude;
    
                    $q->where(function ($geo) use ($lat, $lng, $rayon) {
                        $geo->whereNotNull('latitude')
                            ->whereNotNull('longitude')
                            ->whereRaw(
                                '(6371.0 * acos(LEAST(1.0::double precision, GREATEST(-1.0::double precision, cos(radians(CAST(? AS double precision))) * cos(radians(CAST(latitude AS double precision))) * cos(radians(CAST(longitude AS double precision)) - radians(CAST(? AS double precision))) + sin(radians(CAST(? AS double precision))) * sin(radians(CAST(latitude AS double precision))))))) <= CAST(? AS double precision)',
                                [$lat, $lng, $lat, $rayon]
                            );
                    })->orWhere(function ($sansGps) use ($villeNorm, $villeBrute) {
                        // Inclut aussi un lieu de la même ville qui n'aurait pas de GPS renseigné
                        $sansGps->whereNull('latitude')
                            ->where(function ($txt) use ($villeNorm, $villeBrute) {
                                $txt->whereRaw(
                                    "translate(lower(ville), 'éèêëàâäîïôöùûüç', 'eeeeaaaiioouuuc') LIKE ?",
                                    ['%' . $villeNorm . '%']
                                )->orWhereRaw('TRIM(codepostal) = ?', [$villeBrute]);
                            });
                    });
                } else {
                    $q->whereRaw(
                        "translate(lower(ville), 'éèêëàâäîïôöùûüç', 'eeeeaaaiioouuuc') LIKE ?",
                        ['%' . $villeNorm . '%']
                    )->orWhereRaw('TRIM(codepostal) = ?', [$villeBrute]);
                }
            };
    
            // 3. Cherche dans offres.lieu OU (si aucune offre localisée) dans association.lieu
            $query->where(function ($q) use ($filtreLieu) {
                $q->whereHas('offres.lieu', $filtreLieu)
                  ->orWhere(function ($repli) use ($filtreLieu) {
                      $repli->where('modalitepresence', 'PRESENTIEL')
                            ->whereDoesntHave('offres', fn ($o) => $o->whereNotNull('idlieu'))
                            ->whereHas('association.lieu', $filtreLieu);
                  });
            });
        }

    // Filtre par catégorie (domaine)
    if ($request->filled('categorie')) {
        $categorie = strtoupper($request->input('categorie'));
        $query->whereHas('association', function ($q) use ($categorie) {
            $q->where('codedomaine', $categorie);
        });
    }

    // Filtre par type d’activité
    if ($request->filled('activite')) {
        $activite = strtoupper($request->input('activite'));
        $query->whereHas('activites', function ($q) use ($activite) {
            $q->where('type_activite.codeactivite', $activite);
        });
    }

    // Filtre par lieu de réalisation
    if ($request->filled('modalite')) {
        $query->where('modalitepresence', $request->input('modalite'));
    }

    // Filtre par disponibilité (nature)
    if ($request->filled('disponibilite')) {
        $query->where('nature', strtoupper($request->input('disponibilite')));
    }

    $missions = $query->orderByDesc('publieele')
        ->paginate(12)
        ->withQueryString();

    $domaines = Domaine::orderBy('libelle')->get();
    $typesActivite = TypeActivite::orderBy('libelle')->get();
    $villes = Lieu::whereNotNull('ville')
        ->distinct()
        ->orderBy('ville')
        ->pluck('ville');

    return view('missions', compact(
        'missions',
        'recherche',
        'domaines',
        'typesActivite',
        'villes',
        'lieuReference',
        'rayon'
    ));
}

    public function create(Request $request)
    {
        $compte = $request->user();
        abort_unless($compte, 403, 'Vous devez être connecté pour créer une mission.');

        // Associations où le compte est référent ou administrateur actif
        $adhesions = AdhesionMembre::with('association')
            ->where('idcompte', $compte->idcompte)
            ->where('actif', true)
            ->whereIn('role', ['REFERENT', 'ADMINISTRATEUR'])
            ->get();

        abort_if(
            $adhesions->isEmpty(),
            403,
            'Vous devez être référent ou administrateur actif d’une association pour créer une mission.'
        );

        $selectedAssociationId = (int) $request->query('association', $adhesions->first()->idassociation);
        $associationSelectionnee = $adhesions->firstWhere('idassociation', $selectedAssociationId)?->association
            ?? $adhesions->first()->association;

        $typesActivite = TypeActivite::orderBy('libelle')->get();
        $lieux = Lieu::orderBy('ville')->orderBy('rue')->get();

        return view('missions.create', compact(
            'adhesions',
            'associationSelectionnee',
            'typesActivite',
            'lieux'
        ));
    }

    public function store(Request $request)
    {
        $compte = $request->user();
        abort_unless($compte, 403, 'Vous devez être connecté pour créer une mission.');

        // Vérifie que l'utilisateur connecté est bien référent ou admin actif de l'association sélectionnée
        $adhesion = AdhesionMembre::where('idcompte', $compte->idcompte)
            ->where('idassociation', $request->input('idassociation'))
            ->where('actif', true)
            ->whereIn('role', ['REFERENT', 'ADMINISTRATEUR'])
            ->first();

        abort_unless($adhesion, 403, 'Vous n’avez pas les droits pour créer une mission pour cette association.');

        $estPonctuelle = $request->input('nature') === 'PONCTUELLE';
        $inscriptionDirecte = $estPonctuelle && $request->boolean('inscriptiondirecte');

        $validated = $request->validate([
            'idassociation' => ['required', 'integer', 'exists:association,idassociation'],
            'titre' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'nature' => ['required', Rule::in(['REGULIERE', 'PONCTUELLE'])],
            'modalitepresence' => ['required', Rule::in(['PRESENTIEL', 'DISTANCE'])],
            'idlieu' => ['nullable', 'integer', 'exists:lieu,idlieu', 'required_if:modalitepresence,PRESENTIEL'],
            'sensible' => ['nullable', 'boolean'],
            'justificatifsexiges' => ['nullable', 'string', 'required_if:sensible,1,true'],
            'competencessouhaitees' => ['nullable', 'string'],
            'informationspratiques' => ['nullable', 'string'],
            'formationproposee' => ['nullable', 'string'],
            'debutsouhaite' => ['nullable', 'date'],
            'duree' => ['nullable', 'string', 'max:255'],
            'frequence' => ['nullable', 'string', 'max:255'],
            'statut' => ['required', Rule::in(['BROUILLON', 'PUBLIEE'])],
            'activites' => ['nullable', 'array'],
            'activites.*' => ['string', 'exists:type_activite,codeactivite'],

            // Créneaux requis si mission ponctuelle avec inscription directe
            'creneaux' => [$inscriptionDirecte ? 'required' : 'nullable', 'array', $inscriptionDirecte ? 'min:1' : 'min:0'],
            'creneaux.*.debut_creneau' => [$inscriptionDirecte ? 'required' : 'nullable', 'date'],
            'creneaux.*.fin_creneau' => [$inscriptionDirecte ? 'required' : 'nullable', 'date', 'after:creneaux.*.debut_creneau'],
            'creneaux.*.capacite' => [$inscriptionDirecte ? 'required' : 'nullable', 'integer', 'min:1'],
        ], [
            'idlieu.required_if' => 'Veuillez choisir un lieu pour une mission en présentiel.',
            'justificatifsexiges.required_if' => 'Les justificatifs exigés sont obligatoires pour une mission sensible.',
            'creneaux.required' => 'Ajoutez au moins un créneau pour une mission ponctuelle avec inscription directe.',
            'creneaux.*.fin_creneau.after' => 'La fin du créneau doit être postérieure au début.',
            'creneaux.*.capacite.min' => 'Le nombre de places doit être supérieur ou égal à 1.',
        ]);

        $now = now();
        $estPubliee = $validated['statut'] === 'PUBLIEE';
        $estSensible = $request->boolean('sensible');
        $idLieu = $validated['modalitepresence'] === 'PRESENTIEL' ? (int) $validated['idlieu'] : null;

        $mission = DB::transaction(function () use (
            $adhesion,
            $validated,
            $inscriptionDirecte,
            $estSensible,
            $estPubliee,
            $idLieu,
            $now
        ) {
            // 1. Insertion dans MISSION
            $mission = Mission::create([
                'idassociation' => $adhesion->idassociation,
                'idadhesionmembre' => $adhesion->idadhesionmembre,
                'titre' => trim($validated['titre']),
                'description' => trim($validated['description']),
                'nature' => $validated['nature'],
                'modalitepresence' => $validated['modalitepresence'],
                'sensible' => $estSensible,
                'justificatifsexiges' => $estSensible ? trim($validated['justificatifsexiges']) : null,
                'competencessouhaitees' => $validated['competencessouhaitees'] ?: null,
                'informationspratiques' => $validated['informationspratiques'] ?: null,
                'formationproposee' => $validated['formationproposee'] ?: null,
                'debutsouhaite' => $validated['debutsouhaite'] ?: null,
                'duree' => $validated['duree'] ?: null,
                'frequence' => $validated['frequence'] ?: null,
                'inscriptiondirecte' => $inscriptionDirecte,
                'statut' => $validated['statut'],
                'creele' => $now,
                'soumisele' => $estPubliee ? $now : null,
                'publieele' => $estPubliee ? $now : null,
                'derniereconfirmation' => $estPubliee ? $now : null,
            ]);

            // 2. Activités liées (table MOBILISER_ACTIVITE)
            if (!empty($validated['activites'])) {
                $mission->activites()->sync($validated['activites']);
            }

            // 3. Création des créneaux et offres associées
            if ($inscriptionDirecte && !empty($validated['creneaux'])) {
                foreach ($validated['creneaux'] as $creneauData) {
                    $creneau = Creneau::create([
                        'idmission' => $mission->idmission,
                        'debut_creneau' => $creneauData['debut_creneau'],
                        'fin_creneau' => $creneauData['fin_creneau'],
                    ]);

                    OffreMission::create([
                        'idmission' => $mission->idmission,
                        'idcreneau' => $creneau->idcreneau,
                        'idlieu' => $idLieu,
                        'capacite' => (int) $creneauData['capacite'],
                    ]);
                }
            } else {
                // Mission régulière (ou ponctuelle sans inscription directe) :
                // 1 offre sans créneau ni capacité, identique aux missions 1, 3, 52..55 de backup.sql
                OffreMission::create([
                    'idmission' => $mission->idmission,
                    'idcreneau' => null,
                    'idlieu' => $idLieu,
                    'capacite' => null,
                ]);
            }

            return $mission;
        });

        return redirect()
            ->route('missions.show', $mission->idmission)
            ->with('status', 'Mission créée avec succès !');
    }

    public function show(Request $request, Mission $mission)
    {
        //DJIBRIL
        abort_unless($mission->statut === 'PUBLIEE', 404);

            $mission->load([
                'association.domaine',
                'activites',
                'offres' => function ($query) {
                    $query->withCount(['engagements as inscrits' => function ($q) {
                        $q->whereHas('inscription', function ($i) {
                            $i->where('statut', 'CONFIRMEE');
                        });
                    }]);
                },
                'offres.lieu',
                'offres.creneau',
            ]);

            $localites = $mission->offres->pluck('lieu')->filter()->unique('idlieu')->values();

            $lieuChoisi = $request->integer('lieu');
            if (! $localites->contains('idlieu', $lieuChoisi)) {
                $lieuChoisi = $localites->count() === 1 ? $localites->first()->idlieu : null;
            }

            $offresChoisies = $mission->offres
                ->filter(function ($offre) use ($mission, $lieuChoisi) {
                    return $mission->modalitepresence === 'DISTANCE'
                        || (int) $offre->idlieu === (int) $lieuChoisi;
                })
                ->sortBy(fn ($offre) => $offre->creneau?->debut_creneau);

            // Engagements du bénévole connecté sur cette mission (créneaux déjà réservés, candidature en cours)
            $benevole = $request->user()?->benevole;
            $offresInscrit = [];
            $dejaCandidat = false;

            if ($benevole) {
                $engagements = Engagement::where('idbenevole', $benevole->idbenevole)
                    ->whereIn('idoffremission', $mission->offres->pluck('idoffremission'));

                $offresInscrit = (clone $engagements)
                    ->whereHas('inscription', fn ($q) => $q->where('statut', 'CONFIRMEE'))
                    ->pluck('idoffremission')
                    ->all();

                $dejaCandidat = (clone $engagements)
                    ->whereHas('candidature', fn ($q) => $q->whereNotIn('statut', ['ARCHIVEE', 'REFUSEE', 'ANNULEE']))
                    ->exists();
            }

            return view('mission-detail', compact(
                'mission', 'localites', 'lieuChoisi', 'offresChoisies', 'benevole', 'offresInscrit', 'dejaCandidat'
            ));
    }

    public function edit(Mission $mission)
    {
        return view('missions.edit', compact('mission'));
    }

    public function update(Request $request, Mission $mission)
    {
        $validated = $request->validate([
            'titre' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'nature' => ['required', Rule::in(['REGULIERE', 'PONCTUELLE'])],
            'modalitepresence' => ['required', Rule::in(['PRESENTIEL', 'DISTANCE'])],
            'sensible' => ['nullable', 'boolean'],
            'justificatifsexiges' => ['nullable', 'string', 'required_if:sensible,1,true'],
            'inscriptiondirecte' => [
                'required',
                'boolean',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value && $request->input('nature') !== 'PONCTUELLE') {
                        $fail("L'inscription directe n'est possible que pour une mission ponctuelle.");
                    }
                },
            ],
            'competencessouhaitees' => ['nullable', 'string'],
            'informationspratiques' => ['nullable', 'string'],
            'formationproposee' => ['nullable', 'string'],
            'debutsouhaite' => ['nullable', 'date'],
            'duree' => ['nullable', 'string', 'max:255'],
            'frequence' => ['nullable', 'string', 'max:255'],
        ]);

        $mission->update($validated);

        return redirect()
            ->route('missions.show', $mission->idmission)
            ->with('success', 'Mission mise à jour.');
    }

    public function mesMissions(Request $request)
    {
        $compte = $request->user();

        $adhesions = AdhesionMembre::with('association')
            ->where('idcompte', $compte->idcompte)
            ->where('actif', true)
            ->whereIn('role', ['REFERENT', 'ADMINISTRATEUR'])
            ->get();

        abort_if($adhesions->isEmpty(), 403, 'Accès réservé aux référents et administrateurs d’association.');

        $associationIds = $adhesions->pluck('idassociation');
        $filtreAssociation = $request->filled('association') ? (int) $request->input('association') : null;

        $query = Mission::with(['association.domaine', 'offres.lieu', 'offres.creneau'])
            ->whereIn('idassociation', $associationIds);

        if ($filtreAssociation && $associationIds->contains($filtreAssociation)) {
            $query->where('idassociation', $filtreAssociation);
        }

        $missions = $query->orderByDesc('creele')
            ->orderByDesc('idmission')
            ->paginate(12)
            ->withQueryString();

        return view('missions.mes-missions', compact('missions', 'adhesions', 'filtreAssociation'));
    }

    public function destroy(Request $request, Mission $mission)
    {
        $compte = $request->user();

        $estAutorise = AdhesionMembre::where('idcompte', $compte->idcompte)
            ->where('idassociation', $mission->idassociation)
            ->where('actif', true)
            ->whereIn('role', ['REFERENT', 'ADMINISTRATEUR'])
            ->exists();

        abort_unless($estAutorise, 403, 'Vous n’avez pas le droit de supprimer cette mission.');

        $offreIds = $mission->offres()->pluck('idoffremission');
        $aDesEngagements = $offreIds->isNotEmpty()
            && DB::table('engagement')->whereIn('idoffremission', $offreIds)->exists();

        $aDesLiensMetier = $aDesEngagements
            || DB::table('rapport_mission')->where('idmission', $mission->idmission)->exists()
            || DB::table('dossier_controle')->where('idmission', $mission->idmission)->exists()
            || DB::table('signalement')->where('idmission', $mission->idmission)->exists();

        if ($aDesLiensMetier) {
            return back()->with(
                'error',
                'Impossible de supprimer cette mission car elle possède déjà des engagements, rapports ou suivis liés.'
            );
        }

        DB::transaction(function () use ($mission) {
            $mission->activites()->detach();
            DB::table('favoriser_mission')->where('idmission', $mission->idmission)->delete();
            DB::table('message_mission')->where('idmission', $mission->idmission)->delete();
            DB::table('diffusion_partenaire')->where('idmission', $mission->idmission)->delete();

            $mission->offres()->delete();
            $mission->creneaux()->delete();

            $mission->delete();
        });

        return redirect()
            ->route('missions.mes-missions')
            ->with('status', 'Mission supprimée avec succès.');
    }
}
