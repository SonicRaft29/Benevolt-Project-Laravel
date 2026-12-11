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
            // abonnement.statut : le code marque 'REMPLACE' l'ancien abonnement actif.
            $this->relaxer('abonnement', 'statut', 'ck_abonnement_statut', ['EN_ATTENTE', 'ACTIF', 'SUSPENDU', 'RESILIE', 'EXPIRE', 'REMPLACE']);
            // disponibilite : le code écrit JOURNEE/SOIREE et SEMAINE/WEEKEND/VACANCES.
            $this->relaxer('disponibilite', 'periode', 'ck_disponibilite_periode', ['Matin', 'Apres-midi', 'Journee', 'Soiree', 'JOURNEE', 'SOIREE']);
            $this->relaxer('disponibilite', 'jours', 'ck_disponibilite_jours', ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche', 'SEMAINE', 'WEEKEND', 'VACANCES']);
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        // Retour arrière volontaire : on ne rétrécit que si aucune ligne n'utilise les nouvelles valeurs.
        DB::transaction(function () {
            DB::statement("SET LOCAL lock_timeout='5s'");
            if (DB::table('abonnement')->where('statut', 'REMPLACE')->exists()) {
                throw new RuntimeException('Retour arrière impossible : des abonnements sont marqués REMPLACE.');
            }
            if (DB::table('disponibilite')->whereIn('periode', ['JOURNEE', 'SOIREE'])->orWhereIn('jours', ['SEMAINE', 'WEEKEND', 'VACANCES'])->exists()) {
                throw new RuntimeException('Retour arrière impossible : des disponibilités utilisent les nouvelles valeurs.');
            }
            DB::statement('ALTER TABLE abonnement DROP CONSTRAINT IF EXISTS ck_abonnement_statut');
            DB::statement("ALTER TABLE abonnement ADD CONSTRAINT ck_abonnement_statut CHECK (statut IN ('EN_ATTENTE','ACTIF','SUSPENDU','RESILIE','EXPIRE'))");
            DB::statement('ALTER TABLE disponibilite DROP CONSTRAINT IF EXISTS ck_disponibilite_periode');
            DB::statement("ALTER TABLE disponibilite ADD CONSTRAINT ck_disponibilite_periode CHECK (periode IN ('Matin','Apres-midi','Journee','Soiree'))");
            DB::statement('ALTER TABLE disponibilite DROP CONSTRAINT IF EXISTS ck_disponibilite_jours');
            DB::statement("ALTER TABLE disponibilite ADD CONSTRAINT ck_disponibilite_jours CHECK (jours IN ('Lundi','Mardi','Mercredi','Jeudi','Vendredi','Samedi','Dimanche'))");
        });
    }

    /** Remplace la contrainte CHECK de type liste sur une colonne par la liste complète utilisée par le code. */
    private function relaxer(string $table, string $colonne, string $nom, array $valeurs): void
    {
        $contraintes = DB::select(
            "SELECT conname FROM pg_constraint WHERE conrelid = ?::regclass AND contype = 'c' AND pg_get_constraintdef(oid) ILIKE ? AND pg_get_constraintdef(oid) ILIKE '%ARRAY%'",
            [$table, '%'.$colonne.'%']
        );
        foreach ($contraintes as $contrainte) {
            DB::statement('ALTER TABLE '.$table.' DROP CONSTRAINT IF EXISTS "'.$contrainte->conname.'"');
        }
        $liste = implode("','", $valeurs);
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$nom} CHECK ({$colonne} IN ('{$liste}'))");
    }
};
