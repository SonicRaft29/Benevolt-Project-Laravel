<?php

namespace App\Support;

use Illuminate\Database\Query\Expression;

class Binaire
{
    /**
     * Valeur à écrire dans une colonne binaire (bytea sur PostgreSQL).
     *
     * PostgreSQL refuse les octets bruts passés en paramètre texte (SQLSTATE 22021,
     * « invalid byte sequence for encoding UTF8 ») : il faut le format hex '\x…'::bytea.
     * Sur les autres pilotes (sqlite en test), la chaîne brute convient telle quelle.
     */
    public static function pourColonneBinaire(?string $octets): mixed
    {
        if ($octets === null) {
            return null;
        }
        // Lecture de la configuration plutôt que DB::getDriverName() : ne déclenche pas
        // l'établissement d'une connexion (le pilote pgsql se connecterait immédiatement).
        $pilote = config('database.connections.'.config('database.default').'.driver');

        // Expression construite directement : DB::raw() établirait une connexion.
        return $pilote === 'pgsql' ? new Expression(self::hexBytea($octets)) : $octets;
    }

    /** Format hex PostgreSQL d'une valeur bytea, échappé pour être embarqué dans le SQL. */
    public static function hexBytea(string $octets): string
    {
        return "'\\x".bin2hex($octets)."'::bytea";
    }
}
