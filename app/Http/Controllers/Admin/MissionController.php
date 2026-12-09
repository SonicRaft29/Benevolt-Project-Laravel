<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DossierControle;
use App\Models\Mission;
use App\Services\ModerationMissions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MissionController extends Controller
{
    public function index(Request $request)
    {
        $juridique = $request->routeIs('admin.juridique.*');
        $data = $request->validate(['q' => ['nullable', 'string', 'max:150'], 'statut' => ['nullable', Rule::in(array_keys(Mission::STATUTS))]]);
        $missions = Mission::with('association')
            ->when($juridique, fn ($q) => $q->where('statut', 'EN_ATTENTE_JURIDIQUE')->where('sensible', true))
            ->when(! $juridique && $request->filled('statut'), fn ($q) => $q->where('statut', $data['statut']))
            ->when($request->filled('q'), fn ($q) => $q->whereRaw('LOWER(titre) LIKE ?', ['%'.mb_strtolower(trim($data['q'])).'%']))
            ->orderBy('soumisele')->paginate(20)->withQueryString();

        return view('admin.missions.index', compact('missions', 'juridique'));
    }

    public function show(Request $request, Mission $mission, ModerationMissions $service)
    {
        $juridique = $request->routeIs('admin.juridique.*');
        abort_if($juridique && (! $mission->sensible || $mission->statut !== 'EN_ATTENTE_JURIDIQUE'), 404);
        $mission->load('association', 'activites', 'offres.lieu', 'offres.creneau');
        $dossier = $service->dossier($mission);
        $dossiers = DossierControle::where('idmission', $mission->idmission)->where('type', 'MODERATION_ANNONCE')
            ->with('etapes.auteur.compte')->orderByDesc('iddossiercontrole')->get();

        return view('admin.missions.show', compact('mission', 'juridique', 'dossier', 'dossiers'));
    }

    public function decision(Request $request, Mission $mission, ModerationMissions $service)
    {
        $juridique = $request->routeIs('admin.juridique.*');
        $data = $request->validate([
            'decision' => ['required', Rule::in($juridique ? ['AVIS_FAVORABLE', 'AVIS_DEFAVORABLE'] : ['PUBLIEE', 'MODIFICATIONS_DEMANDEES', 'REFUSEE'])],
            'motif' => ['nullable', 'string', 'max:1500', 'required_unless:decision,PUBLIEE'],
            'justificatifsexiges' => ['nullable', 'string', 'max:1500', 'required_if:decision,AVIS_FAVORABLE'],
        ]);
        $service->decider($request->user(), $mission, $data['decision'], $data['motif'] ?? null, $data['justificatifsexiges'] ?? null);

        return redirect()->route($juridique ? 'admin.juridique.index' : 'admin.missions.show', $juridique ? [] : ['mission' => $mission])
            ->with('status', 'Décision enregistrée et notification préparée pour le référent.');
    }
}
