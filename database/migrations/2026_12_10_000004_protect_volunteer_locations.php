<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lieu', function (Blueprint $table) {
            $table->boolean('adresse_benevole_privee')->default(false);
        });
    }

    public function down(): void
    {
        // Retirer cette protection exposerait les adresses dans les listes de lieux.
        if (\Illuminate\Support\Facades\DB::table('lieu')->where('adresse_benevole_privee', true)->exists()) {
            throw new RuntimeException('Des adresses bénévoles privées existent : conserver la protection ou les traiter avant le retour arrière.');
        }
        Schema::table('lieu', fn (Blueprint $table) => $table->dropColumn('adresse_benevole_privee'));
    }
};
