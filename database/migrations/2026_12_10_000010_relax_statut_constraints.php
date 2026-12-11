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
            // Le code écrit des statuts ajoutés après le schéma initial : on assouplit les
            // contraintes CHECK de type "statut IN (...)" (découvertes par le catalogue, car
            // leur nom d'origine est inconnu) pour accepter l'ensemble des valeurs utilisées.
            // Union des valeurs d'origine de la base et de celles écrites par le code :
            // ADD CONSTRAINT valide les lignes existantes, il faut donc conserver les deux jeux.
            $this->relaxer('mission', 'statut', 'ck_mission_statut', ['BROUILLON', 'SOUMISE', 'PUBLIEE', 'SUSPENDUE', 'ARCHIVEE', 'REFUSEE', 'EN_ATTENTE_MODERATION', 'EN_ATTENTE_JURIDIQUE', 'MODIFICATIONS_DEMANDEES']);
            $this->relaxer('candidature', 'statut', 'ck_candidature_statut', ['EN_COURS', 'ACCEPTEE', 'REFUSEE', 'ARCHIVEE', 'ENVOYEE', 'PARTICIPATION_VALIDEE', 'ANNULEE']);
            $this->relaxer('dossier_controle', 'statut', 'ck_dossier_controle_statut', ['OUVERT', 'EN_COURS', 'EN_ATTENTE_COMPLEMENT', 'CLOS', 'ACCEPTE', 'REFUSE', 'MODIFICATIONS_DEMANDEES', 'EXPIRE']);
            $this->relaxer('etape_controle', 'decision', 'ck_etape_controle_decision', ['EXAMEN', 'DEMANDE_COMPLEMENT', 'VALIDATION', 'REFUS', 'CLOTURE', 'PUBLIEE', 'MODIFICATIONS_DEMANDEES', 'REFUSEE', 'AVIS_FAVORABLE', 'AVIS_DEFAVORABLE', 'RETENIR_TRANSMETTRE', 'REFUSER']);
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::transaction(function () {
            DB::statement("SET LOCAL lock_timeout='5s'");
            if (DB::table('candidature')->whereIn('statut', ['ENVOYEE', 'PARTICIPATION_VALIDEE', 'ANNULEE'])->exists()) {
                throw new RuntimeException('Retour arrière impossible : des candidatures utilisent les nouveaux statuts. Aucun statut n’a été modifié.');
            }
            DB::statement('ALTER TABLE candidature DROP CONSTRAINT IF EXISTS ck_candidature_statut');
            DB::statement("ALTER TABLE candidature ADD CONSTRAINT ck_candidature_statut CHECK (statut IN ('EN_COURS','ACCEPTEE','REFUSEE','ARCHIVEE'))");
            // mission, dossier_controle et etape_controle restent assouplis (valeurs documentées).
        });
    }

    /** Remplace la contrainte CHECK de type liste sur une colonne par la liste complète utilisée par le code. */
    private function relaxer(string $table, string $colonne, string $nom, array $valeurs): void
    {
        // pg_get_constraintdef rend une IN-list sous la forme "= ANY (ARRAY[...])" : on ne touche
        // qu'aux CHECK de ce type, ce qui préserve les autres règles (ex. motif d'archivage).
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
