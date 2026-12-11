<?php

namespace App\Http\Controllers;

use App\Models\Benevole;
use App\Models\MediaAssociation;
use App\Support\ImagePublique;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ImagePubliqueController extends Controller
{
    public function __invoke(string $chemin)
    {
        abort_unless(ImagePublique::cheminValide($chemin), 404);

        // Priorité à la copie en base (media_association.contenu) : reproductible via la base
        // partagée, indépendante du dossier storage ignoré par Git.
        if (Schema::hasColumn('media_association', 'contenu')) {
            $media = MediaAssociation::where('ressource', $chemin)->whereNotNull('contenu')->first();
            if ($media && in_array($media->contenu_mime, ImagePublique::MIMES, true)) {
                $contenu = is_resource($media->contenu) ? stream_get_contents($media->contenu) : $media->contenu;

                return response($contenu, 200, [
                    'Content-Type' => $media->contenu_mime,
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'public, max-age=86400',
                ]);
            }
        }

        // Photos de bénévoles en base (benevole.photo_contenu).
        if (Schema::hasColumn('benevole', 'photo_contenu')) {
            $benevole = Benevole::where('photo', $chemin)->whereNotNull('photo_contenu')->first();
            if ($benevole && in_array($benevole->photo_mime, ImagePublique::MIMES, true)) {
                $contenu = is_resource($benevole->photo_contenu) ? stream_get_contents($benevole->photo_contenu) : $benevole->photo_contenu;

                return response($contenu, 200, [
                    'Content-Type' => $benevole->photo_mime,
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'public, max-age=86400',
                ]);
            }
        }

        abort_unless(Storage::disk('public')->exists($chemin), 404);
        abort_unless(in_array(Storage::disk('public')->mimeType($chemin), ImagePublique::MIMES, true), 404);

        return Storage::disk('public')->response($chemin, null, ['X-Content-Type-Options' => 'nosniff']);
    }
}
