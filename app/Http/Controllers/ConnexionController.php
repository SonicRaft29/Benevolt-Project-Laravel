<?php

namespace App\Http\Controllers;

use App\Models\Compte;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ConnexionController extends Controller
{
    public function create(Request $request): View
    {
        $espace = in_array($request->query('espace'), ['benevole', 'association', 'personnel'], true)
            ? $request->query('espace') : 'benevole';

        return view('auth.connexion', compact('espace'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:4096'],
            'espace' => ['required', Rule::in(['benevole', 'association', 'personnel'])],
        ], [
            'email.required' => 'Renseignez votre adresse e-mail.',
            'email.email' => 'Renseignez une adresse e-mail valide.',
            'email.max' => 'L’adresse e-mail est trop longue.',
            'password.required' => 'Renseignez votre mot de passe.',
            'password.max' => 'Le mot de passe est trop long.',
            'espace.required' => 'Choisissez votre espace.',
            'espace.in' => 'Choisissez un espace valide.',
        ]);

        $email = Str::lower(trim($data['email']));
        $key = 'connexion:'.hash('sha256', $email.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages([
                'email' => "Trop de tentatives. Réessayez dans {$seconds} secondes.",
            ]);
        }

        $credentials = [
            'password' => $data['password'],
            fn (Builder $query) => $query->whereRaw('LOWER(emailconnexion) = ?', [$email])
                ->whereIn('statut', ['ACTIF', 'EN_ATTENTE'])
                ->whereNotNull('motdepassehache')->where('motdepassehache', '<>', ''),
        ];

        $erreur = 'Connexion impossible. Vérifiez vos identifiants et l’espace choisi, ou contactez le responsable de votre compte.';
        // Laravel appelle cette fonction uniquement après vérification du mot de passe.
        if (! Auth::attemptWhen($credentials, function (Compte $compte) use ($data, &$erreur) {
            if ($data['espace'] === 'benevole' && $compte->statut === 'EN_ATTENTE' && $compte->benevole()->exists()) {
                $erreur = $compte->hasVerifiedEmail()
                    ? 'Votre adresse e-mail est confirmée. L’équipe Benevolt doit encore valider votre inscription.'
                    : 'Confirmez votre adresse e-mail avec le dernier lien reçu. Vous pouvez demander un nouveau lien ci-dessous.';

                return false;
            }

            return $compte->peutAcceder($data['espace'])
                || ($data['espace'] === 'association' && $compte->peutConsulterAttenteAssociation());
        })) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => $erreur,
            ]);
        }

        RateLimiter::clear($key);

        // E-mail informatif de connexion (désactivable dans les paramètres du compte).
        try {
            Auth::user()->notify(new \App\Notifications\ConnexionEffectuee(
                now()->format('d/m/Y à H:i'),
                (string) $request->ip(),
                Str::limit((string) $request->userAgent(), 200),
            ));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Notification de connexion non envoyée.', ['compte' => Auth::id()]);
        }

        $request->session()->regenerate();
        $request->session()->put('espace', $data['espace']);
        $request->session()->forget('url.intended');

        $route = $data['espace'] === 'association' && ! Auth::user()->peutAcceder('association')
            ? 'association.attente' : $data['espace'].'.dashboard';

        return redirect()->route($route);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Vous êtes déconnecté.');
    }
}
