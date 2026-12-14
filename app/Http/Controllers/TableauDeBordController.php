<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class TableauDeBordController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $espaces = array_unique([$request->session()->get('espace', 'benevole'), 'benevole', 'association', 'personnel']);

        foreach ($espaces as $espace) {
            if ($request->user()->peutAcceder($espace)) {
                return redirect()->route($espace.'.dashboard');
            }
            if ($espace === 'association' && $request->user()->peutConsulterAttenteAssociation()) {
                return redirect()->route('association.attente');
            }
        }

        abort(403, 'Votre compte ne dispose pas d’un accès actif à cet espace.');
    }

    public function benevole(Request $request, \App\Services\CompletionProfil $completion): View
    {
        $benevole = $request->user()->benevole;

        $misesEnRelation = collect();
        $suggestions = collect();
        if (Schema::hasTable('engagement') && Schema::hasTable('mission')) {
            // Dernières mises en relation (candidatures et inscriptions récentes).
            $misesEnRelation = \App\Models\Engagement::where('idbenevole', $benevole->idbenevole)
                ->where(fn ($q) => $q->whereHas('inscription')->orWhereHas('candidature'))
                ->with('offre.mission.association', 'inscription', 'candidature')
                ->orderByDesc('date_creation')->orderByDesc('idengagement')
                ->limit(5)->get();

            // Missions suggérées : annonces publiées proches du lieu du bénévole (ou à distance),
            // hors celles où il est déjà engagé.
            $suggestions = \App\Models\Mission::publiques()
                ->with('association', 'offres.lieu')
                ->whereDoesntHave('offres.engagements', fn ($q) => $q->where('idbenevole', $benevole->idbenevole))
                ->when($benevole->idlieu, function ($q) use ($benevole) {
                    $ville = $benevole->lieu?->ville;
                    if ($ville) {
                        $q->where(fn ($qq) => $qq->where('modalitepresence', 'DISTANCE')
                            ->orWhereHas('offres.lieu', fn ($l) => $l->where('ville', $ville)));
                    }
                })
                ->orderByDesc('publieele')->orderByDesc('idmission')
                ->limit(5)->get();
        }

        return view('dashboard.benevole', ['compte' => $request->user(),
            'completion' => $completion->calculer($benevole),
            'misesEnRelation' => $misesEnRelation,
            'suggestions' => $suggestions]);
    }

    public function association(Request $request): View
    {
        return view('dashboard.association', [
            'compte' => $request->user(),
            'associations' => $request->user()->associations()->with('logo')->orderBy('association.nom')->get(),
        ]);
    }

    public function personnel(Request $request): View
    {
        return view('dashboard.personnel', [
            'compte' => $request->user(),
            'administrateur' => $request->user()->administrateur()->firstOrFail(),
        ]);
    }
}
