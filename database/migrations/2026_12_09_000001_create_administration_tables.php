<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parametre_plateforme', function (Blueprint $table) {
            $table->unsignedSmallInteger('id')->primary();
            $table->boolean('validation_benevoles')->default(true);
            $table->boolean('validation_associations')->default(true);
            $table->timestamp('modifiele')->nullable();
        });
        DB::table('parametre_plateforme')->insert([
            'id' => 1, 'validation_benevoles' => true, 'validation_associations' => true,
        ]);

        Schema::create('validation_compte', function (Blueprint $table) {
            $table->integer('idcompte')->primary();
            $table->string('espace', 20);
            $table->integer('idassociation')->nullable();
            $table->string('statut', 30);
            $table->timestamp('demandele');
            $table->timestamp('traiteele')->nullable();
            $table->integer('idadministrateur')->nullable();
            $table->text('motif')->nullable();
            $table->index(['espace', 'statut']);
            $table->foreign('idcompte')->references('idcompte')->on('compte');
            $table->foreign('idassociation')->references('idassociation')->on('association');
            $table->foreign('idadministrateur')->references('idadministrateur')->on('administrateur');
        });

        Schema::create('journal_administration', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->integer('idadministrateur')->nullable();
            $table->string('action', 80);
            $table->string('objet', 40);
            $table->bigInteger('idobjet')->nullable();
            $table->text('motif')->nullable();
            $table->timestamp('date');
            $table->index(['objet', 'idobjet']);
            $table->index('date');
            $table->foreign('idadministrateur')->references('idadministrateur')->on('administrateur');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_administration');
        Schema::dropIfExists('validation_compte');
        Schema::dropIfExists('parametre_plateforme');
    }
};
