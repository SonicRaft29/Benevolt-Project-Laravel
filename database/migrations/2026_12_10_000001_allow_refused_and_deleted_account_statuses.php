<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::transaction(function () {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('ALTER TABLE compte DROP CONSTRAINT IF EXISTS ck_compte_statut');
            DB::statement("ALTER TABLE compte ADD CONSTRAINT ck_compte_statut CHECK (statut IN ('EN_ATTENTE', 'ACTIF', 'SUSPENDU', 'DESACTIVE', 'REFUSE', 'SUPPRIME'))");
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::transaction(function () {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            DB::statement('LOCK TABLE compte IN ACCESS EXCLUSIVE MODE');
            if (DB::table('compte')->whereIn('statut', ['REFUSE', 'SUPPRIME'])->exists()) {
                throw new RuntimeException('Retour arrière impossible : des comptes refusés ou supprimés utilisent les nouveaux statuts. Aucun compte n’a été modifié.');
            }
            DB::statement('ALTER TABLE compte DROP CONSTRAINT IF EXISTS ck_compte_statut');
            DB::statement("ALTER TABLE compte ADD CONSTRAINT ck_compte_statut CHECK (statut IN ('EN_ATTENTE', 'ACTIF', 'SUSPENDU', 'DESACTIVE'))");
        });
    }
};
