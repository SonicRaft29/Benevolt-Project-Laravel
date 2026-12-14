<?php

namespace App\Support;

use App\Models\Benevole;
use App\Models\MediaAssociation;
use Illuminate\Support\Facades\Schema;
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
        if (! self::cheminValide($chemin) || ! self::existe($chemin)) {
            return null;
        }

        return route('medias.image', ['chemin' => $chemin]);
    }

    /** Le média existe s'il est sur le disque public ou stocké en base (logo ou photo). */
    private static function existe(string $chemin): bool
    {
        if (Storage::disk('public')->exists($chemin)
            && in_array(Storage::disk('public')->mimeType($chemin), self::MIMES, true)) {
            return true;
        }
        if (Schema::hasColumn('media_association', 'contenu')
            && MediaAssociation::where('ressource', $chemin)->whereNotNull('contenu')->exists()) {
            return true;
        }

        return Schema::hasColumn('benevole', 'photo_contenu')
            && Benevole::where('photo', $chemin)->whereNotNull('photo_contenu')->exists();
    }
}
