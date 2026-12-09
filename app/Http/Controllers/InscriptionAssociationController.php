<?php

namespace App\Http\Controllers;

use App\Http\Requests\InscriptionAssociationRequest;
use App\Models\Domaine;
use App\Services\InscrireAssociation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class InscriptionAssociationController extends Controller
{
    public function create(): View
    {
        return view('auth.inscription-association', [
            'domaines' => Domaine::orderBy('libelle')->get(),
        ]);
    }

    public function store(InscriptionAssociationRequest $request, InscrireAssociation $inscrire): RedirectResponse
    {
        $compte = $inscrire->handle($request->validated());

        if ($compte->statut !== 'ACTIF') {
            return redirect()->route('login')->with('status',
                'Votre association a été enregistrée. L’équipe Benevolt doit valider votre inscription avant votre première connexion.');
        }

        Auth::login($compte);
        $request->session()->regenerate();
        $request->session()->put('espace', 'association');
        $request->session()->forget('url.intended');

        return redirect()->route('association.dashboard')
            ->with('status', 'Le compte de votre association a bien été créé. Bienvenue dans votre Espace Asso !');
    }
}
