<?php

namespace App\Http\Controllers;

use App\Models\Mission;
use App\Models\Domaine;
use App\Models\TypeActivite;
use App\Models\Association;
use App\Models\Lieu;
use App\Models\OffreMission;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MissionController extends Controller
{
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

    $recherche = Str::squish($request->input('recherche') ?? '');
    $query = Mission::with(['association.domaine', 'offres.lieu'])
        ->where('statut', 'PUBLIEE')
        ->rechercher($recherche);

    $lieuReference = null;
    $rayon = $request->filled('rayon') ? (int) $request->input('rayon') : null;

    // Recherche par ville / code postal et rayon (formule de Haversine)
    if ($request->filled('ville')) {
        $ville = trim($request->input('ville'));

        if ($rayon !== null) {
            // Recherche les coordonnées GPS de la ville de référence dans la table lieu
            $lieuReference = Lieu::whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->where(function ($q) use ($ville) {
                    $q->where('ville', 'ILIKE', $ville)
                      ->orWhere('codepostal', $ville)
                      ->orWhere('ville', 'ILIKE', '%' . $ville . '%');
                })
                ->orderByRaw('CASE WHEN LOWER(ville) = LOWER(?) THEN 0 ELSE 1 END', [$ville])
                ->first();

            if ($lieuReference) {
                $lat = (float) $lieuReference->latitude;
                $lng = (float) $lieuReference->longitude;

                $query->whereHas('offres.lieu', function ($q) use ($lat, $lng, $rayon) {
                    $q->whereNotNull('latitude')
                      ->whereNotNull('longitude')
                      ->whereRaw(
                          '(6371 * acos(LEAST(1.0, GREATEST(-1.0, cos(radians(?)) * cos(radians(latitude)) * cos(radians(longitude) - radians(?)) + sin(radians(?)) * sin(radians(latitude)))))) <= ?',
                          [$lat, $lng, $lat, $rayon]
                      );
                });
            } else {
                // Repli si la ville saisie n'a pas de coordonnées enregistrées
                $query->whereHas('offres.lieu', function ($q) use ($ville) {
                    $q->where('ville', 'ILIKE', '%' . $ville . '%')
                      ->orWhere('codepostal', $ville);
                });
            }
        } else {
            // Sans rayon : filtre classique sur la ville ou le code postal
            $query->whereHas('offres.lieu', function ($q) use ($ville) {
                $q->where('ville', 'ILIKE', '%' . $ville . '%')
                  ->orWhere('codepostal', $ville);
            });
        }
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

    public function create()
    {
        return view('missions.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'idassociation' => ['required', 'integer', 'exists:association,idassociation'],
            'idadhesionmembre' => [
                'required',
                'integer',
                Rule::exists('adhesion_membre', 'idadhesionmembre')
                    ->where('idassociation', $request->input('idassociation')),
            ],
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

        $validated['statut'] = 'BROUILLON';
        $validated['creele'] = now();

        $mission = Mission::create($validated);

        return redirect()
            ->route('missions.show', $mission->idmission)
            ->with('success', 'Mission créée en brouillon.');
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

        return view('mission-detail', compact('mission', 'localites', 'lieuChoisi', 'offresChoisies'));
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

    public function delete(Mission $mission)
    {
        $mission->delete();

        return redirect()
            ->route('missions.index')
            ->with('success', 'Mission supprimée.');
    }
}
