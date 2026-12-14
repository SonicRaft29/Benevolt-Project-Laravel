<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchemaAdministration
{
    public static function creer(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('compte', function (Blueprint $t) {
            $t->increments('idcompte');
            $t->string('nom');
            $t->string('prenom');
            $t->string('emailconnexion')->unique();
            $t->timestamp('creele');
            $t->enum('statut', ['EN_ATTENTE', 'ACTIF', 'SUSPENDU', 'DESACTIVE', 'REFUSE', 'SUPPRIME'])->nullable();
            $t->string('motdepassehache')->nullable();
            $t->boolean('emailvalide')->default(false);
            $t->boolean('majoriteattestee')->nullable();
            $t->timestamp('conditionsaccepteesle')->nullable();
            $t->timestamp('confidentialiteaccepeele')->nullable();
        });
        Schema::create('administrateur', function (Blueprint $t) {
            $t->increments('idadministrateur');
            $t->integer('idcompte')->unique();
            $t->string('service');
            $t->foreign('idcompte')->references('idcompte')->on('compte');
        });
        Schema::create('lieu', function (Blueprint $t) {
            $t->increments('idlieu');
            $t->string('ville')->nullable();
            $t->string('codepostal')->nullable();
            $t->string('rue')->nullable();
            $t->string('departement')->nullable();
            $t->boolean('adresse_benevole_privee')->default(false);
            $t->decimal('latitude', 9, 6)->nullable();
            $t->decimal('longitude', 9, 6)->nullable();
        });
        Schema::create('domaine', function (Blueprint $t) {
            $t->string('codedomaine')->primary();
            $t->string('libelle');
        });
        Schema::create('association', function (Blueprint $t) {
            $t->increments('idassociation');
            $t->string('nom');
            $t->string('numerornaousiren');
            $t->string('codedomaine');
            $t->integer('idlieu');
            $t->integer('idadministrateur')->nullable();
            $t->string('statutverification')->default('EN_ATTENTE');
            $t->timestamp('dateverification')->nullable();
            foreach (['telephone', 'emailcontact', 'siteweb', 'presentation', 'horairespermanence', 'accueilformation'] as $champ) {
                $t->text($champ)->nullable();
            }
        });
        Schema::create('benevole', function (Blueprint $t) {
            $t->increments('idbenevole');
            $t->integer('idcompte')->unique();
            $t->integer('idlieu')->nullable();
            $t->boolean('diponible')->nullable();
            $t->date('datenaissance')->nullable();
            foreach (['telephone', 'photo', 'presentation', 'motivation'] as $champ) {
                $t->text($champ)->nullable();
            }
        });
        Schema::create('adhesion_membre', function (Blueprint $t) {
            $t->increments('idadhesionmembre');
            $t->integer('idassociation');
            $t->integer('idcompte');
            $t->string('role');
            $t->boolean('actif');
        });
        Schema::create('formule', function (Blueprint $t) {
            $t->string('codeformule')->primary();
            $t->integer('nb_annonce_max');
        });
        Schema::create('abonnement', function (Blueprint $t) {
            $t->increments('idabonnement');
            $t->integer('idassociation');
            $t->string('codeformule');
            $t->date('debut');
            $t->date('fin');
            $t->string('statut');
            $t->boolean('reconduction_automatic')->default(false);
            $t->string('reference_reseau')->nullable();
            $t->foreign('codeformule')->references('codeformule')->on('formule');
        });
        Schema::create('mission', function (Blueprint $t) {
            $t->increments('idmission');
            $t->integer('idassociation');
            $t->integer('idadhesionmembre');
            $t->string('titre');
            $t->text('description');
            $t->string('videopresentation', 2048)->nullable();
            $t->string('nature');
            $t->string('modalitepresence');
            $t->boolean('sensible')->default(false);
            $t->boolean('inscriptiondirecte')->default(false);
            $t->string('statut');
            foreach (['justificatifsexiges', 'competencessouhaitees', 'informationspratiques', 'formationproposee', 'duree', 'frequence'] as $champ) {
                $t->text($champ)->nullable();
            }
            foreach (['creele', 'soumisele', 'publieele', 'derniereconfirmation', 'debutsouhaite'] as $champ) {
                $t->timestamp($champ)->nullable();
            }
        });
        Schema::create('type_activite', function (Blueprint $t) {
            $t->string('codeactivite')->primary();
            $t->string('libelle');
        });
        Schema::create('mobiliser_activite', function (Blueprint $t) {
            $t->integer('idmission');
            $t->string('codeactivite');
            $t->primary(['idmission', 'codeactivite']);
        });
        Schema::create('creneau', function (Blueprint $t) {
            $t->increments('idcreneau');
            $t->integer('idmission');
            $t->timestamp('debut_creneau');
            $t->timestamp('fin_creneau');
        });
        Schema::create('offre_mission', function (Blueprint $t) {
            $t->increments('idoffremission');
            $t->integer('idmission');
            $t->integer('idlieu')->nullable();
            $t->integer('idcreneau')->nullable();
            $t->integer('capacite')->nullable();
        });
        Schema::create('dossier_controle', function (Blueprint $t) {
            $t->increments('iddossiercontrole');
            $t->integer('idmission')->nullable();
            $t->string('type');
            $t->string('statut');
            $t->timestamp('ouvertle');
            $t->timestamp('datelimitetraitement')->nullable();
            $t->timestamp('datederniererelance')->nullable();
        });
        Schema::create('etape_controle', function (Blueprint $t) {
            $t->increments('idetapecontrole');
            $t->integer('iddossiercontrole');
            $t->integer('idadministrateur');
            $t->string('decision');
            $t->text('motif')->nullable();
            $t->timestamp('date');
        });
        Schema::create('engagement', function (Blueprint $t) {
            $t->increments('idengagement');
            $t->integer('idbenevole');
            $t->integer('idoffremission');
            $t->timestamp('date_creation');
        });
        Schema::create('participation', function (Blueprint $t) {
            $t->increments('idparticipation');
            $t->integer('idengagement')->unique();
            $t->timestamp('debuteffectif')->nullable();
            $t->timestamp('date_validation')->nullable();
            $t->timestamp('date_accomplie')->nullable();
        });
        Schema::create('candidature', function (Blueprint $t) {
            $t->integer('idengagement')->primary();
            $t->integer('idconversation')->nullable();
            $t->string('statut');
        });
        Schema::create('inscription', function (Blueprint $t) {
            $t->integer('idengagement')->primary();
            $t->string('statut');
        });

        SchemaMedias::creer();
        SchemaProfil::creer();
        (require base_path('database/migrations/2026_12_09_000001_create_administration_tables.php'))->up();
        (require base_path('database/migrations/2026_12_10_000005_create_evenements_engagement.php'))->up();
        (require base_path('database/migrations/2026_12_10_000007_add_moderation_annonces_to_parametre_plateforme.php'))->up();
        (require base_path('database/migrations/2026_12_10_000008_add_instruction_candidature_and_rappels.php'))->up();
        (require base_path('database/migrations/2026_12_10_000009_create_rappels_annonce.php'))->up();
        (require base_path('database/migrations/2026_12_10_000010_relax_statut_constraints.php'))->up();
        (require base_path('database/migrations/2026_12_10_000011_media_contenu_en_base.php'))->up();
        (require base_path('database/migrations/2026_12_10_000012_relax_abonnement_disponibilite_constraints.php'))->up();
        (require base_path('database/migrations/2026_12_10_000013_photo_contenu_en_base.php'))->up();
        (require base_path('database/migrations/2026_12_11_000014_create_preference_notification_table.php'))->up();
        DB::table('domaine')->insert(['codedomaine' => 'SOLIDARITE', 'libelle' => 'Solidarité']);
        foreach (['DECOUVERTE' => 3, 'BASIQUE' => 3, 'CONFORT' => 9] as $code => $max) {
            DB::table('formule')->insert(['codeformule' => $code, 'nb_annonce_max' => $max]);
        }
        DB::table('lieu')->insert(['idlieu' => 1, 'ville' => 'Annecy', 'codepostal' => '74000', 'rue' => '1 rue du Lac']);
        DB::table('lieu')->insert(['idlieu' => 2, 'ville' => 'Lyon', 'codepostal' => '69001', 'rue' => '2 rue des Fleurs']);
    }
}
