<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation', function (Blueprint $table) {
            $table->unsignedInteger('idengagement')->nullable()->after('idassociation');
            $table->index('idengagement');
            $table->foreign('idengagement')->references('idengagement')->on('engagement')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('conversation', function (Blueprint $table) {
            $table->dropForeign(['idengagement']);
            $table->dropIndex(['idengagement']);
            $table->dropColumn('idengagement');
        });
    }
};
