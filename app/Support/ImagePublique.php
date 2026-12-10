<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

class ImagePublique
{
    public const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    public static function cheminValide(string $chemin): bool
    {
        return strlen($chemin) <= 1024 && ! str_contains($chemin, '..')
            && preg_match('~\A[a-zA-Z0-9_/-]+[a-zA-Z0-9_.-]*\.(?:jpe?g|png|webp)\z~i', $chemin) === 1;
    }

    public static function url(?string $ressource): ?string
    {
        $ressource = trim($ressource ?? '');
        if (filter_var($ressource, FILTER_VALIDATE_URL)) {
            $url = parse_url($ressource);

            return ($url['scheme'] ?? '') === 'https' && ! isset($url['user']) && ! isset($url['pass']) ? $ressource : null;
        }
        $chemin = preg_replace('~^/?storage/~', '', $ressource);
        if (! self::cheminValide($chemin) || ! Storage::disk('public')->exists($chemin)
            || ! in_array(Storage::disk('public')->mimeType($chemin), self::MIMES, true)) {
            return null;
        }

        return route('medias.image', ['chemin' => $chemin]);
    }
}
