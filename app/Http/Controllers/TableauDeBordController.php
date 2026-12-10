<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        return view('dashboard.benevole', ['compte' => $request->user(),
            'completion' => $completion->calculer($request->user()->benevole)]);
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
