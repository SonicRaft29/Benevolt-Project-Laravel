<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class MonCompteController extends Controller
{
    // US : « En tant que bénévole, je veux pouvoir visualiser les informations de mon compte »
    public function __invoke(Request $request): View
    {
        $compte = $request->user();
        $benevole = $compte->benevole()->with('lieu')->firstOrFail();

        return view('benevole.compte', compact('compte', 'benevole'));
    }
}
