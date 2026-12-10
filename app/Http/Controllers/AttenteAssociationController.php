<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class AttenteAssociationController extends Controller
{
    public function __invoke(Request $request)
    {
        $compte = $request->user();
        if (! $compte->peutConsulterAttenteAssociation()) {
            abort_unless($compte->peutAcceder('association'), 403);

            return redirect()->route('association.dashboard');
        }

        $associations = $compte->associations()->with('logo')->where(fn ($q) => $q->whereNull('statutverification')
            ->orWhere('statutverification', '<>', 'VERIFIEE'))->orderBy('association.nom')->get();

        return view('dashboard.association-attente', compact('compte', 'associations'));
    }
}
