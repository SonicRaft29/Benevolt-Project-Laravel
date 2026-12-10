<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class SchemaMedias
{
    public static function creer(): void
    {
        Schema::create('media_association', function (Blueprint $t) {
            $t->increments('idmediaassociation');
            $t->integer('idassociation')->nullable();
            $t->integer('idrapportmission')->nullable();
            $t->enum('type', ['PHOTO', 'VIDEO', 'DOCUMENT', 'LOGO'])->nullable();
            $t->text('ressource')->nullable();
            $t->boolean('accordgalerie')->nullable();
        });
    }
}
