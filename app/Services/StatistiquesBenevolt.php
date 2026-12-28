<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StatistiquesBenevolt
{
    public const DUREE = 300;

    public function lire(): array
    {
        $base = DB::connection();
        $cle = 'statistiques:'.hash('sha256', json_encode([
            $base->getConfig('host'), $base->getConfig('port'), $base->getDatabaseName(),
            $base->getConfig('search_path'), $base->getConfig('username'),
            filemtime(base_path('PowerBI/instantane.sql')),
        ], JSON_THROW_ON_ERROR));

        if ($donnees = Cache::get($cle)) {
            return $donnees;
        }

        // Les fenêtres du navigateur et Desktop partagent la même extraction.
        return Cache::lock($cle.':lecture', 40)->block(5, function () use ($cle) {
            return Cache::remember($cle, self::DUREE, function () {
                $donnees = $this->extraire();
                $donnees['actualisation'] = now()->getTimestamp();
                $donnees['expiration'] = $donnees['actualisation'] + self::DUREE;

                return $donnees;
            });
        });
    }

    protected function extraire(): array
    {
        return DB::transaction(function () {
            DB::statement('SET TRANSACTION READ ONLY');
            DB::statement("SET LOCAL statement_timeout = '30s'");
            $json = DB::scalar(file_get_contents(base_path('PowerBI/instantane.sql')));

            return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        });
    }
}
