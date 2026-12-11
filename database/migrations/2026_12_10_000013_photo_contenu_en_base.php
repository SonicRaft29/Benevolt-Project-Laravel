<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les photos de bénévoles sont aussi stockées en base (octets), comme les logos :
        // la base partagée suffit alors à les afficher sur tous les postes.
        Schema::table('benevole', function (Blueprint $table) {
            $table->binary('photo_contenu')->nullable()->after('photo');
            $table->string('photo_mime', 100)->nullable()->after('photo_contenu');
        });
    }

    public function down(): void
    {
        Schema::table('benevole', function (Blueprint $table) {
            $table->dropColumn(['photo_contenu', 'photo_mime']);
        });
    }
};
