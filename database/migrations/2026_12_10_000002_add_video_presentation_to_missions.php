<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mission', function (Blueprint $table) {
            $table->string('videopresentation', 2048)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mission', fn (Blueprint $table) => $table->dropColumn('videopresentation'));
    }
};
