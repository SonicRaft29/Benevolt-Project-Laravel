<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Instruction des candidatures sensibles : seule la décision juridique et sa date
        // sont conservées (sujet III.2), jamais les antécédents.
        Schema::table('candidature', function (Blueprint $table) {
            $table->string('avis_juridique', 20)->nullable()->after('etat_instruction');
            $table->timestamp('date_avis_juridique')->nullable()->after('avis_juridique');
        });

        // Rappels automatiques (J-3, J-1 avant un créneau, J+15 après le premier échange).
        Schema::create('rappel_engagement', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('idengagement');
            $table->string('type', 30); // RAPPEL_J3, RAPPEL_J1, RAPPEL_J15
            $table->timestamp('creele');
            $table->timestamp('traitele')->nullable();
            $table->timestamp('reprogrammee_le')->nullable();
            $table->unique(['idengagement', 'type']);
            $table->foreign('idengagement')->references('idengagement')->on('engagement')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rappel_engagement');
        Schema::table('candidature', function (Blueprint $table) {
            $table->dropColumn(['avis_juridique', 'date_avis_juridique']);
        });
    }
};
