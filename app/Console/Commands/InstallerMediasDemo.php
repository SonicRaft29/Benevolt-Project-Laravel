<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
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

        return self::SUCCESS;
    }
}
