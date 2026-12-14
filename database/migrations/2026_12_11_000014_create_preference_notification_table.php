<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Préférences d'envoi des e-mails informatifs (US18 et reproche du sprint) :
        // chaque compte peut désactiver type par type. Par défaut tout est actif.
        Schema::create('preference_notification', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->integer('idcompte');
            $table->string('type', 50);
            $table->boolean('actif')->default(true);
            $table->unique(['idcompte', 'type']);
            $table->foreign('idcompte')->references('idcompte')->on('compte')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preference_notification');
    }
};
