<?php

namespace App\Http\Controllers;

use App\Http\Middleware\VerifierAccesEspace;
use App\Models\AdhesionMembre;
use App\Models\Association;
use App\Models\Creneau;
use App\Models\Domaine;
use App\Models\Engagement;
use App\Models\Lieu;
use App\Models\Mission;
use App\Models\OffreMission;
use App\Models\TypeActivite;
use App\Rules\LienYoutube;
use App\Services\DroitsPublication;
use App\Services\ModerationMissions;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class MissionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth')->only(['mesMissions', 'creneaux', 'create', 'store', 'edit', 'update', 'destroy', 'archiver', 'soumettre', 'confirmerActualite']);
        $this->middleware(VerifierAccesEspace::class.':association')->only(['mesMissions', 'creneaux', 'create', 'store', 'edit', 'update', 'destroy', 'archiver', 'soumettre', 'confirmerActualite']);
    }

    public function index(Request $request)
    {
        $request->validate([
            'recherche' => ['nullable', 'string', 'max:200'],
            'ville' => ['nullable', 'string', 'max:255'],
            'rayon' => ['nullable', 'integer', 'min:1', 'max:500'],
            'activite' => ['nullable', 'string', 'max:40'],
            'modalite' => ['nullable', 'string', Rule::in(['PRESENTIEL', 'DISTANCE'])],
            'categorie' => ['nullable', 'string', 'max:40'],
            'disponibilite' => ['nullable', 'string', 'max:20'],
        ], [
            'recherche.string' => 'La recherche doit être un texte.',
            'recherche.max' => 'La recherche ne doit pas dépasser 200 caractères.',
        ]);

        $recherche = $request->input('recherche');

        $query = Mission::with(['association.domaine', 'association.lieu', 'association.logo', 'offres.lieu'])
            ->publiques()
            ->rechercher($recherche);

        $lieuReference = null;
        // 25 km par défaut ; un rayon vide, choisi dans la liste, demande la ville exacte.
        $rayon = $request->has('rayon') ? ($request->filled('rayon') ? (int) $request->input('rayon') : null) : 25;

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
                $lieuReference = Lieu::publics()->whereNotNull('latitude')
                    ->whereNotNull('longitude')
                    ->where(function ($q) use ($villeNorm, $villeBrute) {
                        $q->whereRaw(
                            "translate(lower(ville), 'éèêëàâäîïôöùûüç', 'eeeeaaaiioouuuc') LIKE ?",
                            ['%'.$villeNorm.'%']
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
                                    ['%'.$villeNorm.'%']
                                )->orWhereRaw('TRIM(codepostal) = ?', [$villeBrute]);
                            });
                    });
                } else {
                    $q->whereRaw(
                        "translate(lower(ville), 'éèêëàâäîïôöùûüç', 'eeeeaaaiioouuuc') LIKE ?",
                        ['%'.$villeNorm.'%']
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
        $villes = Lieu::publics()->whereNotNull('ville')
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
        abort_unless($compte?->peutAcceder('association'), 403, 'Vous devez disposer d’un accès associatif actif pour créer une mission.');

        // Associations où le compte est référent ou administrateur actif
        $adhesions = AdhesionMembre::with('association')
            ->where('idcompte', $compte->idcompte)
            ->where('actif', true)
            ->whereIn('role', ['PROPRIETAIRE', 'REFERENT', 'ADMINISTRATEUR'])
            ->whereHas('association', fn ($q) => $q->where('statutverification', 'VERIFIEE'))
            ->get();

        if ($request->filled('association') && $compte->associations()->whereKey($request->query('association'))
            ->where(fn ($q) => $q->whereNull('statutverification')->orWhere('statutverification', '<>', 'VERIFIEE'))->exists()) {
            return redirect()->route('association.attente');
        }

        abort_if(
            $adhesions->isEmpty(),
            403,
            'Vous devez être référent ou administrateur actif d’une association pour créer une mission.'
        );

        $selectedAssociationId = (int) $request->query('association', $adhesions->first()->idassociation);
        $associationSelectionnee = $adhesions->firstWhere('idassociation', $selectedAssociationId)?->association
            ?? $adhesions->first()->association;

        $typesActivite = TypeActivite::orderBy('libelle')->get();
        $lieux = Lieu::publics()->orderBy('ville')->orderBy('rue')->get();
        $droitsParAssociation = $adhesions->mapWithKeys(fn ($a) => [
            $a->idassociation => app(DroitsPublication::class)->situation($a->association),
        ]);

        return view('missions.create', compact(
            'adhesions',
            'associationSelectionnee',
            'typesActivite',
            'lieux',
            'droitsParAssociation'
        ));
    }

    public function store(Request $request)
    {
        $compte = $request->user();
        abort_unless($compte?->peutAcceder('association'), 403, 'Vous devez disposer d’un accès associatif actif pour créer une mission.');

        // Vérifie que l'utilisateur connecté est bien référent ou admin actif de l'association sélectionnée
        $adhesion = AdhesionMembre::where('idcompte', $compte->idcompte)
            ->where('idassociation', $request->input('idassociation'))
            ->where('actif', true)
            ->whereIn('role', ['PROPRIETAIRE', 'REFERENT', 'ADMINISTRATEUR'])
            ->first();

        abort_unless($adhesion, 403, 'Vous n’avez pas les droits pour créer une mission pour cette association.');
        if ($adhesion->association->statutverification !== 'VERIFIEE') {
            return redirect()->route('association.attente');
        }

        $estPonctuelle = $request->input('nature') === 'PONCTUELLE';
        $inscriptionDirecte = $estPonctuelle && $request->boolean('inscriptiondirecte');

        $validated = $request->validate([
            'idassociation' => ['required', 'integer', 'exists:association,idassociation'],
            'titre' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'videopresentation' => ['nullable', 'string', 'max:2048', new LienYoutube],
            'nature' => ['required', Rule::in(['REGULIERE', 'PONCTUELLE'])],
            'modalitepresence' => ['required', Rule::in(['PRESENTIEL', 'DISTANCE'])],
            'idlieu' => ['nullable', 'integer', Rule::exists('lieu', 'idlieu')->where(fn ($q) => $q->where('adresse_benevole_privee', false)), 'required_if:modalitepresence,PRESENTIEL'],
            'lieux_supplementaires' => ['nullable', 'array', 'max:50'],
            'lieux_supplementaires.*' => ['integer', Rule::exists('lieu', 'idlieu')->where(fn ($q) => $q->where('adresse_benevole_privee', false))],
            'sensible' => ['nullable', 'boolean'],
            'justificatifsexiges' => ['nullable', 'string', 'required_if:sensible,1,true'],
            'competencessouhaitees' => ['nullable', 'string'],
            'informationspratiques' => ['nullable', 'string'],
            'formationproposee' => ['nullable', 'string'],
            'debutsouhaite' => ['nullable', 'date'],
            'duree' => ['nullable', 'string', 'max:255'],
            'frequence' => ['nullable', 'string', 'max:255'],
            'statut' => ['required', Rule::in(['BROUILLON', 'EN_ATTENTE_MODERATION'])],
            'activites' => ['nullable', 'array'],
            'activites.*' => ['string', 'exists:type_activite,codeactivite'],

            // Toute mission ponctuelle précise son calendrier, même sans inscription directe.
            'creneaux' => [$estPonctuelle ? 'required' : 'nullable', 'array', $estPonctuelle ? 'min:1' : 'min:0'],
            'creneaux.*.debut_creneau' => [$estPonctuelle ? 'required' : 'nullable', 'date'],
            'creneaux.*.fin_creneau' => [$estPonctuelle ? 'required' : 'nullable', 'date', 'after:creneaux.*.debut_creneau'],
            'creneaux.*.capacite' => [$inscriptionDirecte ? 'required' : 'nullable', 'integer', 'min:1'],
        ], [
            'idlieu.required_if' => 'Veuillez choisir un lieu pour une mission en présentiel.',
            'justificatifsexiges.required_if' => 'Les justificatifs exigés sont obligatoires pour une mission sensible.',
            'creneaux.required' => 'Ajoutez au moins un créneau pour une mission ponctuelle.',
            'creneaux.*.fin_creneau.after' => 'La fin du créneau doit être postérieure au début.',
            'creneaux.*.capacite.min' => 'Le nombre de places doit être supérieur ou égal à 1.',
        ]);

        $now = now();
        $estSoumise = $validated['statut'] === 'EN_ATTENTE_MODERATION';
        $estSensible = $request->boolean('sensible');
        $idLieu = $validated['modalitepresence'] === 'PRESENTIEL' ? (int) $validated['idlieu'] : null;
        $idsLieux = $idLieu === null ? [null] : array_values(array_unique(array_merge([$idLieu], array_map('intval', $validated['lieux_supplementaires'] ?? []))));

        $mission = DB::transaction(function () use (
            $adhesion,
            $validated,
            $inscriptionDirecte,
            $estSensible,
            $estSoumise,
            $idsLieux,
            $estPonctuelle,
            $now
        ) {
            $association = Association::lockForUpdate()->findOrFail($adhesion->idassociation);
            abort_unless($association->statutverification === 'VERIFIEE', 403, 'Votre association doit être vérifiée avant de créer une mission, même en brouillon.');
            if ($estSoumise) {
                foreach ($idsLieux as $idLieu) {
                    app(DroitsPublication::class)->verifier($association, null, $idLieu, $validated['modalitepresence']);
                }
            }
            // 1. Insertion dans MISSION
            $mission = Mission::create([
                'idassociation' => $adhesion->idassociation,
                'idadhesionmembre' => $adhesion->idadhesionmembre,
                'titre' => trim($validated['titre']),
                'description' => trim($validated['description']),
                'videopresentation' => $validated['videopresentation'] ?? null,
                'nature' => $validated['nature'],
                'modalitepresence' => $validated['modalitepresence'],
                'sensible' => $estSensible,
                'justificatifsexiges' => $estSensible ? trim($validated['justificatifsexiges']) : null,
                'competencessouhaitees' => $validated['competencessouhaitees'] ?? null,
                'informationspratiques' => $validated['informationspratiques'] ?? null,
                'formationproposee' => $validated['formationproposee'] ?? null,
                'debutsouhaite' => $validated['debutsouhaite'] ?? null,
                'duree' => $validated['duree'] ?? null,
                'frequence' => $validated['frequence'] ?? null,
                'inscriptiondirecte' => $inscriptionDirecte,
                'statut' => 'BROUILLON',
                'creele' => $now,
                'soumisele' => null,
            ]);

            // 2. Activités liées (table MOBILISER_ACTIVITE)
            if (! empty($validated['activites'])) {
                $mission->activites()->sync($validated['activites']);
            }

            // 3. Création des créneaux et offres associées
            if ($estPonctuelle && ! empty($validated['creneaux'])) {
                foreach ($validated['creneaux'] as $creneauData) {
                    $creneau = Creneau::create([
                        'idmission' => $mission->idmission,
                        'debut_creneau' => $creneauData['debut_creneau'],
                        'fin_creneau' => $creneauData['fin_creneau'],
                    ]);

                    foreach ($idsLieux as $idLieu) {
                        OffreMission::create([
                            'idmission' => $mission->idmission,
                            'idcreneau' => $creneau->idcreneau,
                            'idlieu' => $idLieu,
                            'capacite' => isset($creneauData['capacite']) ? (int) $creneauData['capacite'] : null,
                        ]);
                    }
                }
            } else {
                foreach ($idsLieux as $idLieu) {
                    OffreMission::create([
                        'idmission' => $mission->idmission, 'idcreneau' => null,
                        'idlieu' => $idLieu, 'capacite' => null,
                    ]);
                }
            }

            if ($estSoumise) {
                app(ModerationMissions::class)->appliquerSoumission($mission);
            }

            return $mission;
        });

        $publieeDirectement = $estSoumise && ! $estSensible && ! \App\Models\ParametrePlateforme::exigeModerationAnnonces();

        return redirect()
            ->route('missions.mes-missions')
            ->with('status', ! $estSoumise ? 'Brouillon enregistré.' : ($publieeDirectement ? 'Mission publiée : la vérification préalable des annonces est désactivée.' : 'Mission transmise à Benevolt. Elle sera visible après modération.'));
    }

    public function show(Request $request, Mission $mission)
    {
        abort_unless($mission->statut === 'PUBLIEE' && $mission->association?->statutverification === 'VERIFIEE', 404);
        $request->validate(['lieu' => ['nullable', 'integer', 'min:1']]);

        $mission->load([
            'association.domaine',
            'association.logo',
            'association.videoPresentation',
            'activites',
            'offres' => fn ($query) => $query->lieuxProposes($mission)->avecInscritsConfirmes(),
            'offres.lieu',
            'offres.creneau',
        ]);

        $localites = $mission->modalitepresence === 'DISTANCE' ? collect() : $mission->offres->pluck('lieu')->filter()->unique('idlieu')
            ->sortBy(fn ($lieu) => mb_strtolower($lieu->ville.' '.$lieu->rue))->values();

        $lieuChoisi = null;
        if ($mission->modalitepresence !== 'DISTANCE') {
            if ($request->filled('lieu')) {
                $lieuChoisi = $request->integer('lieu');
                abort_unless($localites->contains('idlieu', $lieuChoisi), 404, 'Ce lieu n’est pas proposé pour cette mission.');
            } elseif ($localites->count() === 1) {
                $lieuChoisi = $localites->first()->idlieu;
            }
        }
        $lieuSelectionne = $localites->firstWhere('idlieu', $lieuChoisi);

        $idsOffresCalendrier = OffreMission::duCalendrier($mission)->pluck('idoffremission')->flip();
        $offresChoisies = $mission->offres
            ->filter(function ($offre) use ($mission, $lieuChoisi, $idsOffresCalendrier) {
                return $idsOffresCalendrier->has($offre->idoffremission)
                    && ($mission->modalitepresence === 'DISTANCE' || (int) $offre->idlieu === (int) $lieuChoisi);
            })
            ->sortBy(fn ($offre) => $offre->creneau?->debut_creneau);

        // Engagements du bénévole connecté sur cette mission (créneaux déjà réservés, candidature en cours)
        $benevole = $request->user()?->peutAcceder('benevole') ? $request->user()->benevole : null;
        $offresInscrit = [];
        $offresCandidate = [];
        $engagementsInscrits = collect();
        $engagementsCandidats = collect();
        $dejaCandidat = false;

        if ($benevole) {
            $engagements = Engagement::where('idbenevole', $benevole->idbenevole)
                ->whereIn('idoffremission', $mission->offres->pluck('idoffremission'))
                ->with('inscription', 'candidature.conversation', 'participation', 'offre.creneau')
                ->when(Schema::hasColumn('conversation', 'idengagement'), fn ($q) => $q->with('conversation'))
                ->get();

            $engagementsInscrits = $engagements->filter(fn ($e) => $e->inscription?->statut === 'CONFIRMEE')->keyBy('idoffremission');
            $offresInscrit = $engagementsInscrits->keys()->all();

            $engagementsCandidats = $engagements->filter(fn ($e) => $e->candidature !== null && ! in_array($e->candidature->statut, ['ARCHIVEE', 'REFUSEE', 'ANNULEE'], true))->keyBy('idoffremission');
            $offresCandidate = $engagementsCandidats->keys()->all();
            $dejaCandidat = $offresChoisies->isNotEmpty() && $offresChoisies->every(fn ($o) => in_array($o->idoffremission, $offresCandidate));
        }

        $estFavori = $benevole && Schema::hasTable('favoriser_mission')
            && DB::table('favoriser_mission')->where('idmission', $mission->idmission)->where('idbenevole', $benevole->idbenevole)->exists();

        return view('mission-detail', compact(
            'mission', 'localites', 'lieuChoisi', 'lieuSelectionne', 'offresChoisies', 'benevole', 'offresInscrit', 'offresCandidate', 'dejaCandidat', 'engagementsInscrits', 'engagementsCandidats', 'estFavori'
        ));
    }

    public function edit(Request $request, Mission $mission)
    {
        $this->autoriserGestion($request, $mission);

        return view('missions.edit', compact('mission'));
    }

    public function update(Request $request, Mission $mission)
    {
        $this->autoriserGestion($request, $mission);
        $validated = $request->validate([
            'titre' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'videopresentation' => ['nullable', 'string', 'max:2048', new LienYoutube],
            'statut' => ['required', Rule::in(['BROUILLON', 'EN_ATTENTE_MODERATION'])],
            'competencessouhaitees' => ['nullable', 'string'],
            'informationspratiques' => ['nullable', 'string'],
            'formationproposee' => ['nullable', 'string'],
            'duree' => ['nullable', 'string', 'max:255'],
            'frequence' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($validated, $mission) {
            $association = Association::lockForUpdate()->findOrFail($mission->idassociation);
            $mission = Mission::lockForUpdate()->findOrFail($mission->idmission);
            abort_unless($association->statutverification === 'VERIFIEE', 403, 'Votre association doit être vérifiée avant de modifier une mission.');
            $soumettre = $validated['statut'] === 'EN_ATTENTE_MODERATION';
            if ($soumettre) {
                $this->verifierSoumission($mission, $association);
            }
            $mission->fill($validated);
            if ($soumettre) {
                app(ModerationMissions::class)->appliquerSoumission($mission);
            } else {
                $mission->statut = 'BROUILLON';
                $mission->soumisele = null;
                $mission->publieele = null;
                $mission->save();
            }
        });

        return redirect()
            ->route('missions.mes-missions')
            ->with('status', 'Mission enregistrée. '.(($validated['statut'] ?? null) === 'EN_ATTENTE_MODERATION'
                ? (\App\Models\ParametrePlateforme::exigeModerationAnnonces() || $mission->sensible ? 'Elle sera visible après vérification par Benevolt.' : 'Elle est publiée, la vérification préalable étant désactivée.')
                : 'Enregistrée en brouillon.'));
    }

    public function mesMissions(Request $request)
    {
        $compte = $request->user();

        abort_unless($compte?->peutAcceder('association'), 403);

        $adhesions = AdhesionMembre::with('association')
            ->where('idcompte', $compte->idcompte)
            ->where('actif', true)
            ->whereIn('role', ['PROPRIETAIRE', 'REFERENT', 'ADMINISTRATEUR'])
            ->whereHas('association', fn ($q) => $q->where('statutverification', 'VERIFIEE'))
            ->get();

        abort_if($adhesions->isEmpty(), 403, 'Accès réservé aux référents et administrateurs d’association.');

        $associationIds = $adhesions->pluck('idassociation');
        $filtreAssociation = $request->filled('association') ? (int) $request->input('association') : null;
        if ($filtreAssociation && $compte->associations()->whereKey($filtreAssociation)
            ->where(fn ($q) => $q->whereNull('statutverification')->orWhere('statutverification', '<>', 'VERIFIEE'))->exists()) {
            return redirect()->route('association.attente');
        }

        $query = Mission::with(['association.domaine', 'offres.lieu', 'offres.creneau', 'dossiersControle.etapes'])
            ->when(Schema::hasTable('rappel_annonce'), fn ($q) => $q->with('rappelsAnnonce'))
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
        $this->autoriserGestion($request, $mission);
        $compte = $request->user();

        $estAutorise = AdhesionMembre::where('idcompte', $compte->idcompte)
            ->where('idassociation', $mission->idassociation)
            ->where('actif', true)
            ->whereIn('role', ['PROPRIETAIRE', 'REFERENT', 'ADMINISTRATEUR'])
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
            $association = Association::lockForUpdate()->findOrFail($mission->idassociation);
            abort_unless($association->statutverification === 'VERIFIEE', 403);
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

    public function archiver(Request $request, Mission $mission)
    {
        $this->autoriserGestion($request, $mission);
        DB::transaction(function () use ($mission) {
            $association = Association::lockForUpdate()->findOrFail($mission->idassociation);
            abort_unless($association->statutverification === 'VERIFIEE', 403);
            $mission = Mission::lockForUpdate()->findOrFail($mission->idmission);
            $mission->update(['statut' => 'ARCHIVEE']);
        });

        return back()->with('status', 'Mission archivée. Elle ne réserve plus de place dans votre quota.');
    }

    public function soumettre(Request $request, Mission $mission)
    {
        $this->autoriserGestion($request, $mission);
        DB::transaction(function () use ($mission) {
            $association = Association::lockForUpdate()->findOrFail($mission->idassociation);
            $mission = Mission::lockForUpdate()->findOrFail($mission->idmission);
            abort_unless(in_array($mission->statut, ['BROUILLON', 'ARCHIVEE'], true), 422, 'Cette annonce ne peut pas être soumise dans son état actuel.');
            $this->verifierSoumission($mission, $association);
            app(ModerationMissions::class)->appliquerSoumission($mission);
        });

        $publiee = $mission->fresh()->statut === 'PUBLIEE';

        return back()->with('status', $publiee ? 'Annonce publiée : la vérification préalable est désactivée.' : 'Annonce soumise à la vérification Benevolt.');
    }

    /** Onglet « Créneaux » de l’annonce (sujet p. 23) : places et inscrits par créneau. */
    public function creneaux(Request $request, Mission $mission)
    {
        $this->autoriserGestion($request, $mission);
        $offres = $mission->offres()
            ->with(['creneau', 'lieu', 'engagements.benevole.compte:idcompte,prenom,nom', 'engagements.inscription'])
            ->avecInscritsConfirmes()
            ->orderBy('idcreneau')->orderBy('idlieu')->orderBy('idoffremission')
            ->get()
            ->filter(fn ($offre) => $offre->creneau !== null || $offre->idcreneau !== null);

        return view('missions.creneaux', compact('mission', 'offres'));
    }

    /** Sujet p. 23 : le référent confirme que l’annonce est toujours d’actualité (tous les 3 mois). */
    public function confirmerActualite(Request $request, Mission $mission)
    {
        $this->autoriserGestion($request, $mission);
        abort_unless($mission->statut === 'PUBLIEE', 422, 'Seule une annonce publiée peut être confirmée.');
        abort_unless(Schema::hasTable('rappel_annonce'), 503, 'Les rappels d’annonces sont en cours de mise à jour.');
        DB::transaction(function () use ($mission) {
            $mission->derniereconfirmation = now();
            $mission->save();
            DB::table('rappel_annonce')->where('idmission', $mission->idmission)
                ->where('type', 'CONFIRMATION_TRIMESTRIELLE')->delete();
        });

        return redirect()->route('missions.mes-missions')
            ->with('status', 'Annonce confirmée comme toujours d’actualité.');
    }

    /** US16 : ajouter / retirer une mission de ses favoris (sujet p. 8, figure 10). */
    public function favori(Request $request, Mission $mission)
    {
        $benevole = $request->user()?->benevole;
        abort_unless($benevole, 403, 'Seuls les bénévoles connectés disposent de favoris.');
        $existe = DB::table('favoriser_mission')
            ->where('idmission', $mission->idmission)->where('idbenevole', $benevole->idbenevole)->exists();
        if ($existe) {
            DB::table('favoriser_mission')
                ->where('idmission', $mission->idmission)->where('idbenevole', $benevole->idbenevole)->delete();
            $message = 'Mission retirée de vos favoris.';
        } else {
            DB::table('favoriser_mission')->insert(['idmission' => $mission->idmission, 'idbenevole' => $benevole->idbenevole]);
            $message = 'Mission ajoutée à vos favoris.';
        }

        return back()->with('status', $message);
    }

    /** US16 : la rubrique « Mes favoris » du bénévole. */
    public function favoris(Request $request)
    {
        $benevole = $request->user()?->benevole;
        abort_unless($benevole, 403, 'Seuls les bénévoles connectés disposent de favoris.');
        $missions = Mission::whereHas('benevolesFavoris', fn ($q) => $q->where('benevole.idbenevole', $benevole->idbenevole))
            ->with('association', 'offres.lieu', 'offres.creneau')
            ->orderByDesc('publieele')->orderByDesc('idmission')
            ->paginate(12)->withQueryString();

        return view('benevole.favoris', compact('missions'));
    }

    private function autoriserGestion(Request $request, Mission $mission): void
    {
        abort_unless($request->user()?->peutAcceder('association') && AdhesionMembre::where('idcompte', $request->user()->idcompte)
            ->where('idassociation', $mission->idassociation)->where('actif', true)
            ->where(fn ($q) => $q->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])
                ->orWhere(fn ($q) => $q->where('role', 'REFERENT')->where('idadhesionmembre', $mission->idadhesionmembre)))->exists(), 403);
        if ($mission->association->statutverification !== 'VERIFIEE') {
            throw new HttpResponseException(redirect()->route('association.attente'));
        }
    }

    private function verifierSoumission(Mission $mission, Association $association): void
    {
        $lieu = $mission->offres()->whereNotNull('idlieu')->value('idlieu');
        app(DroitsPublication::class)->verifier($association, $mission->idmission, $lieu ? (int) $lieu : null, $mission->modalitepresence);
        if (app(DroitsPublication::class)->situation($association)['formule'] === 'DECOUVERTE'
            && $mission->modalitepresence === 'PRESENTIEL'
            && $mission->offres()->where('idlieu', '<>', $association->idlieu)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['mission' => 'Une offre se situe hors du siège autorisé par la formule Découverte.']);
        }
    }
}
