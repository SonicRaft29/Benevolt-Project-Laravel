<?php

namespace App\Http\Controllers;

use App\Models\Benevole;
use App\Models\Compte;
use App\Services\ConfirmationBenevole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class InscriptionBenevoleController extends Controller
{
    // Affiche le formulaire
    public function create(): View
    {
        return view('auth.inscription');
    }

    // Traite le formulaire
    public function store(Request $request, ConfirmationBenevole $confirmation): RedirectResponse
    {
        // E-mail en minuscules, sans espaces autour
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }

        $donnees = $request->validate([
            'prenom' => ['required', 'string', 'max:150'],
            'nom' => ['required', 'string', 'max:150'],
            'email' => ['bail', 'required', 'email', 'max:254', 'unique:compte,emailconnexion'],
            'password' => ['required', 'string', 'min:12', 'max:4096', 'confirmed',
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 72) {
                        $fail('Le mot de passe ne doit pas dépasser 72 octets.');
                    }
                },
                'regex:/[a-z]/', 'regex:/[A-Z]/', 'regex:/[0-9]/', 'regex:/[^A-Za-z0-9]/'],
            'majeur' => ['accepted'],
            'conditions' => ['accepted'],
        ], [
            'required' => 'Le champ :attribute est obligatoire.',
            'max' => 'Le champ :attribute est trop long.',
            'email.email' => "L'adresse e-mail n'est pas valide.",
            'email.unique' => 'Un compte existe déjà avec cette adresse. Connectez-vous ou demandez un nouveau lien de confirmation.',
            'password.min' => 'Le mot de passe doit contenir au moins 12 caractères.',
            'password.regex' => 'Le mot de passe doit contenir une majuscule, une minuscule, un chiffre et un symbole.',
            'password.confirmed' => 'Les deux mots de passe ne sont pas identiques.',
            'majeur.accepted' => 'Vous devez attester que vous êtes majeur pour vous inscrire.',
            'conditions.accepted' => 'Vous devez accepter les CGU et la politique de confidentialité.',
        ], [
            'prenom' => 'prénom',
            'nom' => 'nom',
            'email' => 'adresse e-mail',
            'password' => 'mot de passe',
        ]);

        $maintenant = now();

        $compte = DB::transaction(function () use ($donnees, $maintenant) {
            $compte = Compte::create([
                'nom' => trim($donnees['nom']),
                'prenom' => trim($donnees['prenom']),
                'emailconnexion' => $donnees['email'],
                // Haché automatiquement en bcrypt par le cast 'hashed' du modèle Compte
                'motdepassehache' => $donnees['password'],
                'creele' => $maintenant,
                'emailvalide' => false,
                'majoriteattestee' => true,
                'conditionsaccepteesle' => $maintenant,
                'confidentialiteaccepeele' => $maintenant,
                'statut' => 'EN_ATTENTE',
            ]);

            Benevole::create([
                'idcompte' => $compte->idcompte,
                'diponible' => true,
            ]);

            app(\App\Services\ValidationInscriptions::class)->enregistrer($compte, 'benevole');

            return $compte;
        });

        $etat = $confirmation->envoyer($compte);

        // E-mail de bienvenue (désactivable ensuite dans les paramètres du compte).
        if ($etat !== 'erreur') {
            try {
                $compte->notify(new \App\Notifications\BienvenueInscription($compte->prenom, 'bénévole'));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Notification de bienvenue non envoyée.', ['compte' => $compte->idcompte]);
            }
        }

        return redirect()->route('inscription.envoyee')
            ->with('email', $compte->emailconnexion)->with('creation', true)->with('confirmation', $etat);
    }

    // Page « Vérifiez votre boîte mail »
    public function envoyee(): View
    {
        return view('auth.confirmation');
    }

    public function renvoyer(Request $request, ConfirmationBenevole $confirmation): RedirectResponse
    {
        $email = strtolower(trim($request->validate(['email' => ['required', 'string', 'email', 'max:254']], [
            'email.required' => 'Indiquez votre adresse e-mail.',
            'email.email' => 'Indiquez une adresse e-mail valide.',
            'email.max' => 'Votre adresse e-mail est trop longue.',
        ])['email']));

        $retour = redirect()->route('inscription.envoyee')->with('email', $email);
        $cle = 'confirmation-benevole:'.hash('sha256', $email);
        if (RateLimiter::tooManyAttempts($cle, 1)) {
            return $retour->with('confirmation', 'attente');
        }
        RateLimiter::hit($cle, 60);
        $compte = Compte::where('emailconnexion', $email)->whereIn('statut', ['EN_ATTENTE', 'ACTIF'])
            ->whereHas('benevole')->first();
        $etat = $confirmation->mode($email);
        if ($compte && ! $compte->hasVerifiedEmail()) {
            $etat = $confirmation->envoyer($compte);
        }

        return $retour->with('confirmation', $etat);
    }

    // Ce suivi ne donne pas accès à l’espace bénévole.
    public static function ouvrirSuivi(Request $request, Compte $compte): RedirectResponse
    {
        $request->session()->regenerate();
        $request->session()->put('suivi_benevole', [
            'id' => $compte->idcompte, 'expiration' => now()->addMinutes(30)->timestamp,
        ]);

        return redirect()->route('inscription.attente');
    }

    public function attente(Request $request): RedirectResponse|\Illuminate\Http\Response
    {
        $suivi = $request->session()->get('suivi_benevole');
        $compte = $suivi && $suivi['expiration'] > now()->timestamp
            ? Compte::whereHas('benevole')->find($suivi['id']) : null;
        if (! $compte || ! in_array($compte->statut, ['ACTIF', 'EN_ATTENTE'], true)) {
            $request->session()->forget('suivi_benevole');

            return redirect()->route('login')->with('status', 'Connectez-vous pour vérifier l’état de votre inscription.');
        }

        $etat = match (true) {
            $compte->statut === 'ACTIF' => 'actif',
            ! $compte->hasVerifiedEmail() => 'email',
            $compte->validation?->statut === 'EN_ATTENTE' => 'validation',
            default => 'indisponible',
        };

        return response()->view('auth.attente', compact('etat', 'compte'))
            ->header('Cache-Control', 'private, no-store');
    }

    // Clic sur le lien du mail
    public function verifier(Request $request, string $id, string $hash): View|RedirectResponse
    {
        $compte = Compte::findOrFail($id);
        abort_if($compte->estSupprime(), 404);

        abort_unless(hash_equals(sha1($compte->getEmailForVerification()), $hash), 403);

        if (! $compte->hasVerifiedEmail()) {
            $compte->markEmailAsVerified();
        }

        if ($compte->statut === 'EN_ATTENTE' && $compte->benevole()->exists() && ! $request->user()) {
            return self::ouvrirSuivi($request, $compte);
        }

        return view('auth.message', [
            'titre' => 'Adresse e-mail confirmée',
            'texte' => $compte->statut === 'ACTIF'
                ? 'Merci '.$compte->prenom.', votre compte bénévole est maintenant actif. Vous pouvez vous connecter.'
                : 'Votre adresse e-mail est confirmée. Votre compte reste inaccessible. Contactez l’équipe Benevolt pour connaître son statut.',
            'connexion' => $compte->statut === 'ACTIF',
        ]);
    }
}
