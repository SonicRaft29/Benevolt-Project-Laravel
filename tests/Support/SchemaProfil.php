<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class SchemaProfil
{
    public static function creer(): void
    {
        foreach (['preferer_domaine' => 'codedomaine', 'preferer_activite' => 'codeactivite'] as $table => $code) {
            Schema::create($table, function (Blueprint $t) use ($code) {
                $t->integer('idbenevole');
                $t->string($code);
                $t->primary(['idbenevole', $code]);
            });
        }
        Schema::create('disponibilite', function (Blueprint $t) {
            $t->increments('iddisponibilite');
            $t->integer('idbenevole');
            $t->string('periode');
            $t->string('jours');
        });
    }
}
