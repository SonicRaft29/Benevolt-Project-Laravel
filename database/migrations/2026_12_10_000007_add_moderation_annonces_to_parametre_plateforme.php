<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametre_plateforme', function (Blueprint $table) {
            $table->boolean('moderation_annonces')->default(true)->after('validation_associations');
        });
        // Par défaut, la modération des annonces reste active.
        DB::table('parametre_plateforme')->where('id', 1)->update(['moderation_annonces' => true]);
    }

    public function down(): void
    {
        Schema::table('parametre_plateforme', function (Blueprint $table) {
            $table->dropColumn('moderation_annonces');
        });
    }
};
