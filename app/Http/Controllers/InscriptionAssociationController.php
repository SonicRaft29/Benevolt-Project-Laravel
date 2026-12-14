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

        // E-mail de bienvenue (désactivable ensuite dans les paramètres du compte).
        try {
            $compte->notify(new \App\Notifications\BienvenueInscription($compte->prenom, 'association'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Notification de bienvenue non envoyée.', ['compte' => $compte->idcompte]);
        }

        Auth::login($compte);
        $request->session()->regenerate();
        $request->session()->put('espace', 'association');
        $request->session()->forget('url.intended');

        if (! $compte->peutAcceder('association')) {
            return redirect()->route('association.attente')->with('status',
                'Votre association a été enregistrée. Le service Diffusion doit vérifier votre structure avant la création de missions.');
        }

        return redirect()->route('association.dashboard')
            ->with('status', 'Le compte de votre association a bien été créé. Bienvenue dans votre Espace Asso !');
    }
}
