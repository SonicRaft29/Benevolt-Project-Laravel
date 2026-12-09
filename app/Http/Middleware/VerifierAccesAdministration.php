<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class VerifierAccesAdministration
{
    public function handle(Request $request, Closure $next, ?string $fonction = null): Response
    {
        abort_unless($request->user()?->peutAcceder('personnel'), 403, 'Accès réservé au personnel Benevolt actif.');
        if ($fonction) {
            abort_unless($request->user()->peutAdministrer($fonction), 403, 'Cette rubrique ne relève pas de votre service.');
        }
        abort_unless(Schema::hasTable('parametre_plateforme') && Schema::hasTable('journal_administration'),
            503, 'L’espace d’administration est indisponible pendant sa mise à jour.');
        $request->session()->put('espace', 'personnel');

        return $next($request);
    }
}
