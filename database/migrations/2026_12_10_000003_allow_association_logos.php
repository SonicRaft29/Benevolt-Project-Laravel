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
            DB::statement("SET LOCAL lock_timeout='5s'");
            DB::statement('ALTER TABLE media_association DROP CONSTRAINT IF EXISTS ck_media_association_type');
            DB::statement("ALTER TABLE media_association ADD CONSTRAINT ck_media_association_type CHECK (type IN ('PHOTO', 'VIDEO', 'DOCUMENT', 'LOGO'))");
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::transaction(function () {
            DB::statement("SET LOCAL lock_timeout='5s'");
            DB::statement('LOCK TABLE media_association IN ACCESS EXCLUSIVE MODE');
            if (DB::table('media_association')->where('type', 'LOGO')->exists()) {
                throw new RuntimeException('Retour arrière impossible : des logos utilisent ce type de média. Aucun média n’a été modifié.');
            }
            DB::statement('ALTER TABLE media_association DROP CONSTRAINT IF EXISTS ck_media_association_type');
            DB::statement("ALTER TABLE media_association ADD CONSTRAINT ck_media_association_type CHECK (type IN ('PHOTO', 'VIDEO', 'DOCUMENT'))");
        });
    }
};
