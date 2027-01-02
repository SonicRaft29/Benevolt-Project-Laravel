<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EntetesSecurite
{
    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        $entetes = [
            // Interdit l'affichage du site dans une page tierce (clickjacking).
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            // Sources externes réellement utilisées : images par lien, lecteur YouTube et recherche d'adresse.
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'", "script-src 'self' 'unsafe-inline'", "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: https:", "connect-src 'self' https://data.geopf.fr",
                'frame-src https://www.youtube-nocookie.com', "object-src 'none'", "base-uri 'self'",
                "form-action 'self'", "frame-ancestors 'none'",
            ]),
        ];
        if ($request->isSecure()) {
            $entetes['Strict-Transport-Security'] = 'max-age=31536000';
        }
        foreach ($entetes as $nom => $valeur) {
            if (! $reponse->headers->has($nom)) {
                $reponse->headers->set($nom, $valeur);
            }
        }

        return $reponse;
    }
}
