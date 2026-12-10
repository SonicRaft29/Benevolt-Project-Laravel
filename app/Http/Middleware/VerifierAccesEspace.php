<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifierAccesEspace
{
    public function handle(Request $request, Closure $next, string $espace): Response
    {
        if ($espace === 'association' && ! $request->user()?->peutAcceder('association')
            && $request->user()?->peutConsulterAttenteAssociation()) {
            return redirect()->route('association.attente');
        }
        abort_unless($request->user()?->peutAcceder($espace), 403, 'Votre compte ne dispose pas d’un accès actif à cet espace.');
        $request->session()->put('espace', $espace);

        return $next($request);
    }
}
