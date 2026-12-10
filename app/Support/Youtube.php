<?php

namespace App\Support;

class Youtube
{
    public static function identifiant(?string $lien): ?string
    {
        $lien = trim($lien ?? '');
        if (! filter_var($lien, FILTER_VALIDATE_URL)) {
            return null;
        }
        $url = parse_url($lien);
        $hote = strtolower($url['host'] ?? '');
        if (! in_array($url['scheme'] ?? '', ['https', 'http'], true) || isset($url['user']) || isset($url['pass'])
            || (isset($url['port']) && ! in_array($url['port'], [80, 443], true))) {
            return null;
        }
        $chemin = trim($url['path'] ?? '', '/');
        $id = null;
        if ($hote === 'youtu.be') {
            $id = $chemin;
        } elseif (in_array($hote, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            if ($chemin === 'watch') {
                parse_str($url['query'] ?? '', $parametres);
                $id = $parametres['v'] ?? null;
            } elseif (preg_match('~^(?:embed|shorts|live)/([^/]+)$~', $chemin, $parties)) {
                $id = $parties[1];
            }
        } elseif (in_array($hote, ['youtube-nocookie.com', 'www.youtube-nocookie.com'], true)
            && preg_match('~^embed/([^/]+)$~', $chemin, $parties)) {
            $id = $parties[1];
        }

        return is_string($id) && preg_match('/\A[a-zA-Z0-9_-]{11}\z/', $id) ? $id : null;
    }
}
