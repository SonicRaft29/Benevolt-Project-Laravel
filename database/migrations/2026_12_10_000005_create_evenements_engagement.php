<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evenement_engagement', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('idengagement');
            $table->unsignedInteger('idassociation');
            $table->unsignedInteger('idacteur');
            $table->enum('type', ['DESINSCRIPTION', 'RETRAIT_CANDIDATURE']);
            $table->timestamp('creele');
            $table->text('texte');
            $table->boolean('visible_association')->default(true);
            $table->foreign('idengagement')->references('idengagement')->on('engagement');
            $table->foreign('idassociation')->references('idassociation')->on('association');
            $table->foreign('idacteur')->references('idcompte')->on('compte');
            $table->unique(['idengagement', 'type']);
            $table->index(['idassociation', 'creele']);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('evenement_engagement')->exists()) {
            throw new RuntimeException('Le suivi contient des retraits : conserver cet historique avant un retour arrière.');
        }
        Schema::dropIfExists('evenement_engagement');
    }
};
