<?php

namespace Tests\Feature;

use App\Models\Compte;
use App\Notifications\NouveauMessage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MessagerieTest extends TestCase
{
    private Compte $proprietaire;

    private Compte $referent;

    private Compte $benevole;

    private int $missionPonctuelle;

    private int $offrePonctuelle;

    private int $missionReguliere;

    private int $offreReguliere;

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
        $adhesionReferent = DB::table('adhesion_membre')->insertGetId([
            'idcompte' => $this->referent->idcompte, 'idassociation' => 1, 'role' => 'REFERENT', 'actif' => true,
        ]);

        $this->missionPonctuelle = $this->mission($adhesionReferent, 'Nettoyage des berges du lac', 'PONCTUELLE', true);
        $idCreneau = DB::table('creneau')->insertGetId([
            'idmission' => $this->missionPonctuelle,
            'debut_creneau' => now()->addDays(10)->setTime(9, 0),
            'fin_creneau' => now()->addDays(10)->setTime(12, 0),
        ]);
        $this->offrePonctuelle = DB::table('offre_mission')->insertGetId([
            'idmission' => $this->missionPonctuelle, 'idcreneau' => $idCreneau, 'idlieu' => 1, 'capacite' => 3,
        ]);

        $this->missionReguliere = $this->mission($adhesionReferent, 'Animation d’ateliers zéro déchet - Annecy', 'REGULIERE', false);
        $this->offreReguliere = DB::table('offre_mission')->insertGetId(['idmission' => $this->missionReguliere, 'idlieu' => 1]);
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

    private function mission(int $idAdhesion, string $titre, string $nature, bool $inscriptionDirecte): int
    {
        return DB::table('mission')->insertGetId([
            'idassociation' => 1, 'idadhesionmembre' => $idAdhesion, 'titre' => $titre, 'description' => 'Agir ensemble.',
            'nature' => $nature, 'modalitepresence' => 'PRESENTIEL', 'inscriptiondirecte' => $inscriptionDirecte,
            'sensible' => false, 'statut' => 'PUBLIEE', 'publieele' => now(),
        ]);
    }

    private function idEngagement(): int
    {
        return (int) DB::table('engagement')->latest('idengagement')->value('idengagement');
    }

    public function test_linscription_ouvre_une_conversation_et_les_deux_parties_peuvent_ecrire(): void
    {
        Notification::fake();

        // Inscription directe : une conversation est créée, liée à l’engagement.
        $this->actingAs($this->benevole)->post(route('missions.inscrire', $this->missionPonctuelle), [
            'offre' => $this->offrePonctuelle, 'lieu' => 1,
        ])->assertSessionHasNoErrors();

        $engagement = $this->idEngagement();
        $conversation = DB::table('conversation')->where('idengagement', $engagement)->first();
        $this->assertNotNull($conversation);
        $this->assertSame($this->idBenevole($this->benevole), (int) $conversation->idbenevole);
        $this->assertSame(1, (int) $conversation->idassociation);

        // Le bénévole voit le lien et peut écrire.
        $this->actingAs($this->benevole)->get(route('benevole.engagements'))->assertOk()->assertSee('Voir la conversation');
        $this->actingAs($this->benevole)->get(route('benevole.engagements.conversation', $engagement))->assertOk();
        $this->actingAs($this->benevole)->post(route('benevole.engagements.conversation.messages', $engagement), [
            'message' => 'Bonjour, à quelle heure dois-je arriver ?',
        ])->assertSessionHasNoErrors()->assertRedirect(route('benevole.engagements.conversation', $engagement));
        $this->assertSame(1, DB::table('message')->count());
        Notification::assertSentTo($this->proprietaire, NouveauMessage::class);

        // L’association voit la conversation dans ses mises en relation et répond.
        $this->actingAs($this->proprietaire)->get(route('association.mises-en-relation', 1))
            ->assertOk()->assertSee('Nettoyage des berges du lac')->assertSee('Inscription directe')->assertSee('Camille M.');
        $this->actingAs($this->proprietaire)->get(route('association.mises-en-relation.show', [1, $conversation->idconversation]))
            ->assertOk()->assertSee('à quelle heure dois-je arriver');
        $this->actingAs($this->proprietaire)->post(route('association.mises-en-relation.messages', [1, $conversation->idconversation]), [
            'message' => 'Bonjour Camille, rendez-vous à 8h45.',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('message')->count());
        Notification::assertSentTo($this->benevole, NouveauMessage::class);

        // Le bénévole relit la réponse.
        $this->actingAs($this->benevole)->get(route('benevole.engagements.conversation', $engagement))
            ->assertOk()->assertSee('rendez-vous à 8h45');
    }

    public function test_la_reponse_de_lassociation_fait_passer_la_candidature_en_cours_dechange(): void
    {
        Notification::fake();
        $this->actingAs($this->benevole)->post(route('missions.candidater', $this->missionReguliere), [
            'offre' => $this->offreReguliere, 'lieu' => 1, 'message' => 'Je propose mon aide.',
        ])->assertSessionHasNoErrors();

        $engagement = $this->idEngagement();
        $conversation = DB::table('conversation')->latest('idconversation')->first();

        $this->actingAs($this->proprietaire)->post(route('association.mises-en-relation.messages', [1, $conversation->idconversation]), [
            'message' => 'Merci ! Pouvez-vous venir mardi ?',
        ])->assertSessionHasNoErrors();

        $candidature = DB::table('candidature')->where('idengagement', $engagement)->first();
        $this->assertSame('ACCEPTEE', $candidature->statut);
        $this->assertNotNull($candidature->date_premier_echange);

        // Le bénévole peut répondre à son tour et voit le fil complet.
        $this->actingAs($this->benevole)->post(route('benevole.engagements.conversation.messages', $engagement), [
            'message' => 'Oui, mardi me convient.',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->benevole)->get(route('benevole.engagements.conversation', $engagement))
            ->assertOk()->assertSee('Pouvez-vous venir mardi')->assertSee('Oui, mardi me convient');
        $this->assertSame(3, DB::table('message')->count());
    }

    public function test_une_conversation_archivee_ne_permet_plus_decrire(): void
    {
        $this->actingAs($this->benevole)->post(route('missions.candidater', $this->missionReguliere), [
            'offre' => $this->offreReguliere, 'lieu' => 1, 'message' => 'Bonjour.',
        ])->assertSessionHasNoErrors();
        $engagement = $this->idEngagement();
        $conversation = DB::table('conversation')->latest('idconversation')->first();
        DB::table('conversation')->where('idconversation', $conversation->idconversation)
            ->update(['archivee' => true, 'motifarchivage' => 'Retrait du bénévole.']);

        $this->actingAs($this->benevole)->post(route('benevole.engagements.conversation.messages', $engagement), [
            'message' => 'Encore un message',
        ])->assertSessionHasErrors('message');
        $this->actingAs($this->proprietaire)->post(route('association.mises-en-relation.messages', [1, $conversation->idconversation]), [
            'message' => 'Réponse impossible',
        ])->assertSessionHasErrors('message');
        $this->assertSame(1, DB::table('message')->count());
    }

    public function test_envoi_refuse_sans_droit(): void
    {
        $this->actingAs($this->benevole)->post(route('missions.candidater', $this->missionReguliere), [
            'offre' => $this->offreReguliere, 'lieu' => 1, 'message' => 'Bonjour.',
        ])->assertSessionHasNoErrors();
        $engagement = $this->idEngagement();
        $conversation = DB::table('conversation')->latest('idconversation')->first();

        $autreBenevole = $this->compte('autre@example.test', 'Autre', true);
        $this->actingAs($autreBenevole)->post(route('benevole.engagements.conversation.messages', $engagement), ['message' => 'x'])
            ->assertNotFound();

        $externe = $this->compte('externe@example.test', 'Externe', true);
        $this->actingAs($externe)->post(route('association.mises-en-relation.messages', [1, $conversation->idconversation]), ['message' => 'x'])
            ->assertForbidden();

        // Le référent d’une autre annonce ne peut pas écrire dans cette conversation.
        $adhesionAutre = DB::table('adhesion_membre')->insertGetId([
            'idcompte' => $this->referent->idcompte, 'idassociation' => 1, 'role' => 'REFERENT', 'actif' => true,
        ]);
        $missionAutre = $this->mission($adhesionAutre, 'Collecte au lac', 'REGULIERE', false);
        $this->assertNotSame($this->missionReguliere, $missionAutre);
        // Le référent initial (annonce 1) a le droit ; un référent d’une annonce différente non.
        $referentSans = $this->compte('ref2@example.test', 'Ref2');
        $adh2 = DB::table('adhesion_membre')->insertGetId([
            'idcompte' => $referentSans->idcompte, 'idassociation' => 1, 'role' => 'REFERENT', 'actif' => true,
        ]);
        $this->mission($adh2, 'Autre annonce', 'REGULIERE', false);
        $this->actingAs($referentSans)->post(route('association.mises-en-relation.messages', [1, $conversation->idconversation]), ['message' => 'x'])
            ->assertNotFound();

        $this->assertSame(1, DB::table('message')->count());
    }
}
