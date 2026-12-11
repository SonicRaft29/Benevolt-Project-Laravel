<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class InstallerMediasDemo extends Command
{
    protected $signature = 'benevolt:medias-demo';

    protected $description = 'Réinstalle les médias de démonstration suivis dans Git (database/demo) vers le disque public, après un clone ou une restauration de la base partagée.';

    public function handle(): int
    {
        $source = str_replace('\\', '/', database_path('demo'));
        if (! File::isDirectory($source)) {
            $this->warn('Aucun dossier database/demo : rien à installer.');

            return self::SUCCESS;
        }
        $n = 0;
        foreach (File::allFiles($source) as $fichier) {
            $relatif = ltrim(substr(str_replace('\\', '/', $fichier->getPathname()), strlen($source)), '/');
            Storage::disk('public')->put($relatif, File::get($fichier->getPathname()));
            $n++;
            $this->line('Installé : '.$relatif);
        }
        $this->info($n.' média(s) de démonstration installé(s) dans storage/app/public.');

        // Recopie aussi les octets en base (media_association.contenu) pour les références
        // existantes : la base partagée suffit alors à servir ces images sur tous les postes.
        if (Schema::hasTable('media_association') && Schema::hasColumn('media_association', 'contenu')) {
            $m = 0;
            foreach (\App\Models\MediaAssociation::whereNotNull('ressource')->whereNull('contenu')->get() as $media) {
                $relatif = preg_replace('~^/?storage/~', '', (string) $media->ressource);
                if ((str_starts_with($relatif, 'logos/') || str_starts_with($relatif, 'photos/'))
                    && Storage::disk('public')->exists($relatif)) {
                    $media->update([
                        'contenu' => Storage::disk('public')->get($relatif),
                        'contenu_mime' => Storage::disk('public')->mimeType($relatif),
                    ]);
                    $m++;
                    $this->line('En base : '.$relatif);
                }
            }
            $this->info($m.' média(s) recopié(s) en base.');
        }

        return self::SUCCESS;
    }
}
