<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rappels liés aux annonces (sujet p. 22-23) : relance juridique, retour en brouillon
        // après 7 jours sans correction, confirmation trimestrielle de l'actualité.
        Schema::create('rappel_annonce', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('idmission');
            $table->string('type', 30); // RELANCE_JURIDIQUE, RETOUR_BROUILLON, CONFIRMATION_TRIMESTRIELLE
            $table->timestamp('creele');
            $table->timestamp('traitele')->nullable();
            $table->unique(['idmission', 'type']);
            $table->foreign('idmission')->references('idmission')->on('mission')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rappel_annonce');
    }
};
