<?php

namespace Tests\Feature;

use App\Models\Compte;
use App\Notifications\CandidatureEnregistree;
use App\Notifications\CandidatureRecue;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MisesEnRelationTest extends TestCase
{
    private Compte $proprietaire;

    private Compte $referent;

    private Compte $benevole;

    private int $adhesionReferent;

    private int $missionReferent;

    private int $missionAutre;

    private int $offreReferent;

    private int $offreAutre;

    protected function setUp(): void
    {
        parent::setUp();

        // Base éphémère : ces tests ne touchent jamais au serveur PostgreSQL de la SAÉ.
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        \Tests\Support\SchemaMedias::creer();

        Schema::create('compte', function (Blueprint $table) {
            $table->increments('idcompte');
            $table->string('nom');
            $table->string('prenom');
            $table->string('emailconnexion')->unique();
            $table->timestamp('creele');
            $table->boolean('emailvalide')->nullable();
            $table->string('statut')->nullable();
            $table->string('motdepassehache')->nullable();
        });
        Schema::create('lieu', function (Blueprint $table) {
            $table->boolean('adresse_benevole_privee')->default(false);
            $table->increments('idlieu');
            $table->string('ville');
            $table->string('codepostal')->nullable();
            $table->string('departement')->nullable();
        });
        Schema::create('benevole', function (Blueprint $table) {
            $table->increments('idbenevole');
            $table->unsignedInteger('idlieu')->nullable();
            $table->unsignedInteger('idcompte');
            $table->string('telephone')->nullable();
            $table->boolean('diponible')->nullable();
        });
        Schema::create('domaine', function (Blueprint $table) {
            $table->string('codedomaine')->primary();
            $table->string('libelle');
        });
        Schema::create('association', function (Blueprint $table) {
            $table->string('statutverification')->default('VERIFIEE');
            $table->increments('idassociation');
            $table->string('codedomaine');
            $table->string('nom');
        });
        Schema::create('adhesion_membre', function (Blueprint $table) {
            $table->increments('idadhesionmembre');
            $table->unsignedInteger('idcompte');
            $table->unsignedInteger('idassociation');
            $table->string('role')->nullable();
            $table->boolean('actif')->nullable();
        });
        Schema::create('mission', function (Blueprint $table) {
            $table->increments('idmission');
            $table->unsignedInteger('idassociation');
            $table->unsignedInteger('idadhesionmembre');
            $table->string('titre');
            $table->text('description');
            $table->string('nature');
            $table->string('modalitepresence');
            $table->boolean('inscriptiondirecte');
            $table->boolean('sensible')->default(false);
            $table->string('statut');
            $table->timestamp('publieele')->nullable();
        });
        Schema::create('creneau', function (Blueprint $table) {
            $table->increments('idcreneau');
            $table->unsignedInteger('idmission');
            $table->timestamp('debut_creneau');
            $table->timestamp('fin_creneau');
        });
        Schema::create('offre_mission', function (Blueprint $table) {
            $table->increments('idoffremission');
            $table->unsignedInteger('idmission');
            $table->unsignedInteger('idcreneau')->nullable();
            $table->unsignedInteger('idlieu')->nullable();
            $table->unsignedInteger('capacite')->nullable();
        });
        Schema::create('engagement', function (Blueprint $table) {
            $table->increments('idengagement');
            $table->unsignedInteger('idbenevole');
            $table->unsignedInteger('idoffremission');
            $table->timestamp('date_creation');
        });
        Schema::create('inscription', function (Blueprint $table) {
            $table->unsignedInteger('idengagement')->primary();
            $table->string('statut')->nullable();
            $table->timestamp('date_confirmation')->nullable();
            $table->timestamp('date_annulation')->nullable();
        });
        Schema::create('conversation', function (Blueprint $table) {
            $table->increments('idconversation');
            $table->unsignedInteger('idadhesionmembre')->nullable();
            $table->unsignedInteger('adh_idadhesionmembre')->nullable();
            $table->unsignedInteger('idbenevole');
            $table->unsignedInteger('idassociation');
            $table->unsignedInteger('idengagement')->nullable();
            $table->timestamp('date_ouverture')->nullable();
            $table->timestamp('date_fermeture')->nullable();
            $table->string('motif_fermeture')->nullable();
            $table->string('motifarchivage')->nullable();
            $table->boolean('archivee')->nullable();
        });
        Schema::create('candidature', function (Blueprint $table) {
            $table->unsignedInteger('idengagement')->primary();
            $table->unsignedInteger('idconversation')->nullable();
            $table->string('statut')->nullable();
            $table->string('etat_instruction')->nullable();
            $table->timestamp('date_transmise')->nullable();
            $table->timestamp('date_premier_echange')->nullable();
            $table->text('message_initial')->nullable();
            $table->text('motif_archivage')->nullable();
        });
        Schema::create('message', function (Blueprint $table) {
            $table->increments('idmessage');
            $table->unsignedInteger('idcompte')->nullable();
            $table->unsignedInteger('idconversation');
            $table->text('contenue');
            $table->timestamp('date_envoye');
        });
        Schema::create('participation', function (Blueprint $t) {
            $t->increments('idparticipation');
            $t->integer('idengagement');
            $t->timestamp('date_accomplie')->nullable();
        });

        DB::table('domaine')->insert(['codedomaine' => 'ENVIRONNEMENT', 'libelle' => 'Environnement']);
        DB::table('association')->insert(['idassociation' => 1, 'codedomaine' => 'ENVIRONNEMENT', 'nom' => 'Nature et lac', 'statutverification' => 'VERIFIEE']);
        DB::table('lieu')->insert(['idlieu' => 1, 'ville' => 'Annecy', 'codepostal' => '74000']);

        $this->proprietaire = $this->compte('respasso@example.test', 'Responsable');
        $this->referent = $this->compte('referent@example.test', 'Referent');
        $this->benevole = $this->compte('camille@example.test', 'Camille', true);

        DB::table('adhesion_membre')->insert([
            'idadhesionmembre' => 1, 'idcompte' => $this->proprietaire->idcompte, 'idassociation' => 1,
            'role' => 'PROPRIETAIRE', 'actif' => true,
        ]);
        $this->adhesionReferent = DB::table('adhesion_membre')->insertGetId([
            'idcompte' => $this->referent->idcompte, 'idassociation' => 1, 'role' => 'REFERENT', 'actif' => true,
        ]);

        $this->missionReferent = $this->mission($this->adhesionReferent, 'Animation d’ateliers zéro déchet - Annecy');
        $this->missionAutre = $this->mission(1, 'Collecte de déchets au lac');
        $this->offreReferent = DB::table('offre_mission')->insertGetId(['idmission' => $this->missionReferent, 'idlieu' => 1]);
        $this->offreAutre = DB::table('offre_mission')->insertGetId(['idmission' => $this->missionAutre, 'idlieu' => 1]);
    }

    private function compte(string $email, string $prenom, bool $benevole = false): Compte
    {
        $compte = new Compte;
        $compte->forceFill([
            'nom' => 'Martin', 'prenom' => $prenom, 'emailconnexion' => $email, 'creele' => now(),
            'emailvalide' => true, 'statut' => 'ACTIF', 'motdepassehache' => Hash::make('MotDePasseTest!'),
        ])->save();

        if ($benevole) {
            DB::table('benevole')->insert(['idcompte' => $compte->idcompte, 'idlieu' => 1, 'telephone' => '0450000000', 'diponible' => true]);
        }

        return $compte;
    }

    private function idBenevole(Compte $compte): int
    {
        return (int) DB::table('benevole')->where('idcompte', $compte->idcompte)->value('idbenevole');
    }

    private function mission(int $idAdhesion, string $titre, bool $sensible = false): int
    {
        return DB::table('mission')->insertGetId([
            'idassociation' => 1, 'idadhesionmembre' => $idAdhesion, 'titre' => $titre, 'description' => 'Agir ensemble.',
            'nature' => 'REGULIERE', 'modalitepresence' => 'PRESENTIEL', 'inscriptiondirecte' => false,
            'sensible' => $sensible, 'statut' => 'PUBLIEE', 'publieele' => now(),
        ]);
    }

    /** Crée une candidature + conversation + message directement en base. */
    private function candidature(int $offre, string $message, array $attributs = []): int
    {
        $idBenevole = $this->idBenevole($this->benevole);
        $conversation = DB::table('conversation')->insertGetId([
            'adh_idadhesionmembre' => 1, 'idbenevole' => $idBenevole, 'idassociation' => 1,
            'date_ouverture' => now(), 'archivee' => false,
        ]);
        $engagement = DB::table('engagement')->insertGetId([
            'idbenevole' => $idBenevole, 'idoffremission' => $offre, 'date_creation' => now(),
        ]);
        DB::table('candidature')->insert(array_merge([
            'idengagement' => $engagement, 'idconversation' => $conversation, 'statut' => 'EN_COURS',
            'etat_instruction' => 'A_VERIFIER', 'date_transmise' => now(), 'message_initial' => $message,
        ], $attributs));
        DB::table('message')->insert([
            'idcompte' => $this->benevole->idcompte, 'idconversation' => $conversation, 'contenue' => $message, 'date_envoye' => now(),
        ]);

        return $conversation;
    }

    public function test_le_responsable_voit_la_candidature_et_lit_son_message(): void
    {
        $conversation = $this->candidature($this->offreReferent, 'Bonjour, je souhaite animer des ateliers zéro déchet.');

        $this->actingAs($this->proprietaire)->get(route('association.mises-en-relation', 1))
            ->assertOk()
            ->assertSee('Animation d’ateliers zéro déchet - Annecy')
            ->assertSee('Camille M.')
            ->assertSee('Candidature envoyée')
            ->assertSee('je souhaite animer des ateliers');

        $this->actingAs($this->proprietaire)->get(route('association.mises-en-relation.show', [1, $conversation]))
            ->assertOk()
            ->assertSee('Bonjour, je souhaite animer des ateliers zéro déchet.');
    }

    public function test_le_referent_ne_voit_que_les_candidatures_de_ses_annonces(): void
    {
        $conversationReferent = $this->candidature($this->offreReferent, 'Message pour l’annonce du référent.');
        $conversationAutre = $this->candidature($this->offreAutre, 'Message pour une autre annonce.');

        $this->actingAs($this->referent)->get(route('association.mises-en-relation', 1))
            ->assertOk()
            ->assertSee('Animation d’ateliers zéro déchet - Annecy')
            ->assertDontSee('Collecte de déchets au lac');

        $this->actingAs($this->referent)->get(route('association.mises-en-relation.show', [1, $conversationReferent]))->assertOk();
        $this->actingAs($this->referent)->get(route('association.mises-en-relation.show', [1, $conversationAutre]))->assertNotFound();
    }

    public function test_acces_refuses(): void
    {
        $conversation = $this->candidature($this->offreReferent, 'Message.');
        $externe = $this->compte('externe@example.test', 'Externe', true);

        // Sans aucune adhésion à l’association.
        $this->actingAs($externe)->get(route('association.mises-en-relation', 1))->assertForbidden();
        $this->actingAs($externe)->get(route('association.mises-en-relation.show', [1, $conversation]))->assertForbidden();

        // Un compte bénévole seul n’a pas l’espace association.
        $this->actingAs($this->benevole)->get(route('association.mises-en-relation', 1))->assertForbidden();

        // Conversation d’une autre association, même en étant membre des deux.
        DB::table('association')->insert(['idassociation' => 2, 'codedomaine' => 'ENVIRONNEMENT', 'nom' => 'Autre asso', 'statutverification' => 'VERIFIEE']);
        DB::table('adhesion_membre')->insert(['idcompte' => $this->proprietaire->idcompte, 'idassociation' => 2, 'role' => 'PROPRIETAIRE', 'actif' => true]);
        $this->actingAs($this->proprietaire)->get(route('association.mises-en-relation.show', [2, $conversation]))->assertNotFound();

        // Association non vérifiée.
        DB::table('association')->insert(['idassociation' => 3, 'codedomaine' => 'ENVIRONNEMENT', 'nom' => 'Non vérifiée', 'statutverification' => 'EN_ATTENTE']);
        DB::table('adhesion_membre')->insert(['idcompte' => $this->proprietaire->idcompte, 'idassociation' => 3, 'role' => 'PROPRIETAIRE', 'actif' => true]);
        $this->actingAs($this->proprietaire)->get(route('association.mises-en-relation', 3))->assertForbidden();
    }

    public function test_une_candidature_sensible_non_transmise_reste_invisible(): void
    {
        $missionSensible = $this->mission(1, 'Accompagnement de mineurs', true);
        $offreSensible = DB::table('offre_mission')->insertGetId(['idmission' => $missionSensible, 'idlieu' => 1]);
        $conversation = $this->candidature($offreSensible, 'Message sensible.', ['date_transmise' => null, 'etat_instruction' => 'A_VERIFIER']);

        $this->actingAs($this->proprietaire)->get(route('association.mises-en-relation', 1))
            ->assertOk()->assertDontSee('Accompagnement de mineurs');
        $this->actingAs($this->proprietaire)->get(route('association.mises-en-relation.show', [1, $conversation]))->assertNotFound();
    }

    public function test_une_candidature_transmise_par_message_notifie_le_responsable(): void
    {
        Notification::fake();

        $this->actingAs($this->benevole)->post(route('missions.candidater', $this->missionReferent), [
            'offre' => $this->offreReferent, 'lieu' => 1, 'message' => 'Bonjour, je propose mon aide pour animer.',
        ])->assertSessionHasNoErrors();

        Notification::assertSentTo($this->proprietaire, CandidatureRecue::class);
        Notification::assertSentTo($this->referent, CandidatureRecue::class);
        $this->assertSame(1, DB::table('candidature')->count());
        $this->assertSame(1, DB::table('conversation')->count());
        $this->assertSame(1, DB::table('message')->count());
    }

    public function test_le_benevole_recoit_une_seule_confirmation_avec_le_lien_de_sa_conversation(): void
    {
        Notification::fake();
        $url = route('missions.candidater', $this->missionReferent);
        $donnees = ['offre' => $this->offreReferent, 'lieu' => 1, 'message' => 'Je peux animer un atelier.'];
        $this->actingAs($this->benevole)->post($url, ['message' => ''])->assertSessionHasErrors('message');
        Notification::assertNothingSent();
        $this->post($url, $donnees)->assertSessionHasNoErrors();
        $this->post($url, $donnees)->assertSessionHasErrors('engagement');

        Notification::assertSentToTimes($this->benevole, CandidatureEnregistree::class, 1);
        $notification = Notification::sent($this->benevole, CandidatureEnregistree::class)->first();
        $mail = $notification->toMail($this->benevole);
        $texte = implode(' ', $mail->introLines);
        $this->assertStringContainsString('Nature et lac', $texte);
        $this->assertStringContainsString('Animation d’ateliers zéro déchet - Annecy', $texte);
        $this->assertStringContainsString($donnees['message'], $texte);
        $this->assertStringContainsString('transmis à l’association', $texte);
        $this->assertSame(route('benevole.engagements.conversation', DB::table('engagement')->value('idengagement')), $mail->actionUrl);
    }

    public function test_le_benevole_peut_desactiver_la_confirmation_sans_affecter_le_referent(): void
    {
        Notification::fake();
        (require database_path('migrations/2026_12_11_000014_create_preference_notification_table.php'))->up();
        DB::table('preference_notification')->insert([
            'idcompte' => $this->benevole->idcompte, 'type' => 'engagement', 'actif' => false,
        ]);
        $this->actingAs($this->benevole)->post(route('missions.candidater', $this->missionReferent), [
            'offre' => $this->offreReferent, 'lieu' => 1, 'message' => 'Bonjour.',
        ])->assertSessionHasNoErrors();

        Notification::assertNotSentTo($this->benevole, CandidatureEnregistree::class);
        Notification::assertSentTo($this->referent, CandidatureRecue::class);
    }

    public function test_une_candidature_sensible_ne_notifie_pas_lassociation_tant_que_linstruction_nest_pas_traitee(): void
    {
        Notification::fake();
        $missionSensible = $this->mission(1, 'Accompagnement de mineurs', true);
        $offreSensible = DB::table('offre_mission')->insertGetId(['idmission' => $missionSensible, 'idlieu' => 1]);

        $this->actingAs($this->benevole)->post(route('missions.candidater', $missionSensible), [
            'offre' => $offreSensible, 'lieu' => 1, 'message' => 'Bonjour.',
        ])->assertSessionHasNoErrors();

        Notification::assertNotSentTo($this->proprietaire, CandidatureRecue::class);
        Notification::assertSentTo($this->benevole, CandidatureEnregistree::class, function ($notification) {
            $texte = implode(' ', $notification->toMail($this->benevole)->introLines);

            return str_contains($texte, 'doit être examinée') && ! str_contains($texte, 'a été transmis');
        });
    }
}
