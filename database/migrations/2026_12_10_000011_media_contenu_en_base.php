<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les images des associations (logos) sont aussi stockées en base, sous forme d'octets :
        // la base partagée suffit alors à les répliquer sur tous les postes (plus de
        // dépendance au dossier storage/app/public, ignoré par Git).
        Schema::table('media_association', function (Blueprint $table) {
            $table->binary('contenu')->nullable()->after('ressource');
            $table->string('contenu_mime', 100)->nullable()->after('contenu');
        });
    }

    public function down(): void
    {
        Schema::table('media_association', function (Blueprint $table) {
            $table->dropColumn(['contenu', 'contenu_mime']);
        });
    }
};
