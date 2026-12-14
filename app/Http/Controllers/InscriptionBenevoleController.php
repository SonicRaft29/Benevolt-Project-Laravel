<?php

namespace App\Http\Controllers;

use App\Models\Benevole;
use App\Models\Compte;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InscriptionBenevoleController extends Controller
{
    // Affiche le formulaire
    public function create(): View
    {
        return view('auth.inscription');
    }

    // Traite le formulaire
    public function store(Request $request): RedirectResponse
    {
        // E-mail en minuscules, sans espaces autour
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $donnees = $request->validate([
            'prenom' => ['required', 'string', 'max:150'],
            'nom' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254', 'unique:compte,emailconnexion'],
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
            'email.unique' => 'Un compte existe déjà avec cette adresse e-mail.',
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

        $compte->sendEmailVerificationNotification();

        // E-mail de bienvenue (désactivable ensuite dans les paramètres du compte).
        try {
            $compte->notify(new \App\Notifications\BienvenueInscription($compte->prenom, 'bénévole'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Notification de bienvenue non envoyée.', ['compte' => $compte->idcompte]);
        }

        return redirect()->route('inscription.envoyee')
            ->with('email', $compte->emailconnexion);
    }

    // Page « Vérifiez votre boîte mail »
    public function envoyee(): View
    {
        return view('auth.message', [
            'titre' => 'Vérifiez votre boîte mail',
            'texte' => 'Votre compte a été créé. Nous avons envoyé un lien de confirmation à '
                .(session('email') ?? 'votre adresse e-mail')
                .'. Confirmez votre adresse avec ce lien. Une validation par l’équipe Benevolt peut aussi être nécessaire avant la connexion.',
            'connexion' => false,
        ]);
    }

    // Clic sur le lien du mail
    public function verifier(string $id, string $hash): View
    {
        $compte = Compte::findOrFail($id);
        abort_if($compte->estSupprime(), 404);

        abort_unless(hash_equals(sha1($compte->getEmailForVerification()), $hash), 403);

        if (! $compte->hasVerifiedEmail()) {
            $compte->markEmailAsVerified();
        }

        return view('auth.message', [
            'titre' => 'Adresse e-mail confirmée',
            'texte' => $compte->statut === 'ACTIF'
                ? 'Merci '.$compte->prenom.', votre compte bénévole est maintenant actif. Vous pouvez vous connecter.'
                : 'Votre adresse e-mail est confirmée. Votre compte reste soumis à la décision de l’équipe Benevolt ; cette confirmation ne l’active pas à elle seule.',
            'connexion' => $compte->statut === 'ACTIF',
        ]);
    }
}
