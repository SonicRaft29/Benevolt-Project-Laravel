<?php

namespace Tests\Feature;

use App\Models\Compte;
use App\Notifications\AlerteEngagement;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EngagementBenevoleTest extends TestCase
{
    private int $ponctuelle;

    private int $reguliere;

    private int $creneauLibre;

    private int $creneauPasse;

    private int $creneauComplet;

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
            $table->text('photo')->nullable();
            $table->text('presentation')->nullable();
            $table->text('motivation')->nullable();
            $table->date('datenaissance')->nullable();
            $table->boolean('diponible')->nullable();
        });
        Schema::create('domaine', function (Blueprint $table) {
            $table->string('codedomaine')->primary();
            $table->string('libelle');
        });
        Schema::create('type_activite', function (Blueprint $table) {
            $table->string('codeactivite')->primary();
            $table->string('libelle');
        });
        Schema::create('mobiliser_activite', function (Blueprint $table) {
            $table->unsignedInteger('idmission');
            $table->string('codeactivite');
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
            $table->boolean('archivee')->nullable();
            $table->boolean('archivee2')->nullable();
        });
        Schema::create('candidature', function (Blueprint $table) {
            $table->unsignedInteger('idengagement')->primary();
            $table->unsignedInteger('idconversation')->nullable();
            $table->string('statut')->nullable();
            $table->string('etat_instruction')->nullable();
            $table->timestamp('date_transmise')->nullable();
            $table->timestamp('date_premier_echange')->nullable();
            $table->text('message_initial')->nullable();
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
        DB::table('association')->insert(['idassociation' => 1, 'codedomaine' => 'ENVIRONNEMENT', 'nom' => 'Nature et lac']);
        DB::table('lieu')->insert(['idlieu' => 1, 'ville' => 'Annecy', 'codepostal' => '74000']);
        DB::table('adhesion_membre')->insert([
            'idadhesionmembre' => 1, 'idcompte' => 99, 'idassociation' => 1, 'role' => 'REFERENT', 'actif' => true,
        ]);

        // Mission ponctuelle à inscription directe, avec trois créneaux.
        $this->ponctuelle = $this->mission('Nettoyage des berges du lac - Annecy', 'PONCTUELLE', true);
        $this->creneauLibre = $this->creneau($this->ponctuelle, now()->addDays(10), 2);
        $this->creneauPasse = $this->creneau($this->ponctuelle, now()->subDays(3), 5);
        $this->creneauComplet = $this->creneau($this->ponctuelle, now()->addDays(12), 1);

        $autre = $this->compte('autre@example.test', 'Autre');
        $engagement = DB::table('engagement')->insertGetId([
            'idbenevole' => $this->idBenevole($autre), 'idoffremission' => $this->creneauComplet, 'date_creation' => now(),
        ]);
        DB::table('inscription')->insert(['idengagement' => $engagement, 'statut' => 'CONFIRMEE', 'date_confirmation' => now()]);

        // Mission régulière : une offre sans créneau, on postule par message.
        $this->reguliere = $this->mission('Animation d’ateliers zéro déchet - Annecy', 'REGULIERE', false);
        DB::table('offre_mission')->insert(['idmission' => $this->reguliere, 'idlieu' => 1]);
    }

    private function mission(string $titre, string $nature, bool $inscriptionDirecte): int
    {
        return DB::table('mission')->insertGetId([
            'idassociation' => 1, 'idadhesionmembre' => 1, 'titre' => $titre, 'description' => 'Agir ensemble.',
            'nature' => $nature, 'modalitepresence' => 'PRESENTIEL', 'inscriptiondirecte' => $inscriptionDirecte,
            'statut' => 'PUBLIEE', 'publieele' => now(),
        ]);
    }

    /** @return int idoffremission */
    private function creneau(int $mission, $debut, ?int $capacite): int
    {
        $idCreneau = DB::table('creneau')->insertGetId([
            'idmission' => $mission, 'debut_creneau' => $debut->copy()->setTime(9, 0), 'fin_creneau' => $debut->copy()->setTime(12, 0),
        ]);

        return DB::table('offre_mission')->insertGetId([
            'idmission' => $mission, 'idcreneau' => $idCreneau, 'idlieu' => 1, 'capacite' => $capacite,
        ]);
    }

    private function compte(string $email = 'camille@example.test', string $prenom = 'Camille', bool $benevole = true): Compte
    {
        $compte = new Compte;
        $compte->forceFill([
            'nom' => 'Martin', 'prenom' => $prenom, 'emailconnexion' => $email, 'creele' => now(),
            'emailvalide' => true, 'statut' => 'ACTIF', 'motdepassehache' => Hash::make('MotDePasseTest!'),
        ])->save();

        if ($benevole) {
            DB::table('benevole')->insert([
                'idcompte' => $compte->idcompte, 'idlieu' => 1, 'telephone' => '0450000000',
                'presentation' => 'Étudiante motivée', 'motivation' => 'Aider près de chez moi',
                'datenaissance' => '2005-03-14', 'diponible' => true,
            ]);
        }

        return $compte;
    }

    private function idBenevole(Compte $compte): int
    {
        return (int) DB::table('benevole')->where('idcompte', $compte->idcompte)->value('idbenevole');
    }

    // ----- US : visualiser les informations de mon compte -----

    public function test_un_benevole_visualise_les_informations_de_son_compte(): void
    {
        $compte = $this->compte();

        $this->actingAs($compte)->get('/mon-compte')->assertOk()
            ->assertSee('Camille')->assertSee('Martin')->assertSee('camille@example.test')
            ->assertSee('0450000000')->assertSee('14/03/2005')->assertSee('Annecy')
            ->assertSee('Étudiante motivée')->assertSee('Aider près de chez moi');
    }

    public function test_la_page_compte_est_reservee_aux_benevoles_connectes(): void
    {
        $this->get('/mon-compte')->assertRedirect('/connexion');
        $this->actingAs($this->compte('sans-profil@example.test', 'Sans', false))->get('/mon-compte')->assertForbidden();
    }

    // ----- US : s'inscrire sur un créneau -----

    public function test_un_benevole_sinscrit_sur_un_creneau_et_cree_un_engagement_confirme(): void
    {
        $compte = $this->compte();

        $this->actingAs($compte)->post(route('missions.inscrire', $this->ponctuelle), ['offre' => $this->creneauLibre])
            ->assertSessionHasNoErrors()->assertSessionHas('status');

        $engagement = DB::table('engagement')->where('idbenevole', $this->idBenevole($compte))->first();
        $this->assertNotNull($engagement);
        $this->assertSame($this->creneauLibre, (int) $engagement->idoffremission);
        $this->assertSame('CONFIRMEE', DB::table('inscription')->where('idengagement', $engagement->idengagement)->value('statut'));
        $this->assertSame(0, DB::table('candidature')->count());
    }

    public function test_linscription_envoie_un_seul_mail_de_confirmation_avec_le_creneau(): void
    {
        Notification::fake();
        $compte = $this->compte();
        $url = route('missions.inscrire', $this->ponctuelle);
        $this->actingAs($compte)->post($url, ['offre' => $this->creneauLibre])->assertSessionHasNoErrors();
        $this->post($url, ['offre' => $this->creneauLibre])->assertSessionHasErrors('engagement');

        Notification::assertSentToTimes($compte, AlerteEngagement::class, 1);
        $texte = Notification::sent($compte, AlerteEngagement::class)->first()->texte;
        $this->assertStringContainsString(DB::table('mission')->where('idmission', $this->ponctuelle)->value('titre'), $texte);
        $this->assertMatchesRegularExpression('~le \d{2}/\d{2}/\d{4} de \d{2}h\d{2} à \d{2}h\d{2}~u', $texte);
    }

    public function test_la_page_mission_propose_le_bouton_puis_indique_linscription(): void
    {
        $compte = $this->compte();

        $this->actingAs($compte)->get(route('missions.show', ['mission' => $this->ponctuelle, 'lieu' => 1]))
            ->assertOk()->assertSee('M’inscrire', false);

        $this->actingAs($compte)->post(route('missions.inscrire', $this->ponctuelle), ['offre' => $this->creneauLibre]);

        $this->actingAs($compte)->get(route('missions.show', ['mission' => $this->ponctuelle, 'lieu' => 1]))
            ->assertOk()->assertSee('Vous êtes inscrit(e)');
    }

    public function test_on_ne_sinscrit_pas_deux_fois_sur_le_meme_creneau(): void
    {
        $compte = $this->compte();
        $this->actingAs($compte)->post(route('missions.inscrire', $this->ponctuelle), ['offre' => $this->creneauLibre]);
        $this->actingAs($compte)->post(route('missions.inscrire', $this->ponctuelle), ['offre' => $this->creneauLibre])
            ->assertSessionHasErrors('engagement');

        $this->assertSame(1, DB::table('engagement')->where('idbenevole', $this->idBenevole($compte))->count());
    }

    public function test_un_creneau_complet_est_refuse(): void
    {
        $compte = $this->compte();
        $this->actingAs($compte)->post(route('missions.inscrire', $this->ponctuelle), ['offre' => $this->creneauComplet])
            ->assertSessionHasErrors('engagement');

        $this->assertSame(0, DB::table('engagement')->where('idbenevole', $this->idBenevole($compte))->count());
    }

    public function test_un_creneau_termine_est_refuse(): void
    {
        $compte = $this->compte();
        $this->actingAs($compte)->post(route('missions.inscrire', $this->ponctuelle), ['offre' => $this->creneauPasse])
            ->assertSessionHasErrors('engagement');

        $this->assertSame(0, DB::table('engagement')->where('idbenevole', $this->idBenevole($compte))->count());
    }

    public function test_un_creneau_dune_autre_mission_est_refuse(): void
    {
        $compte = $this->compte();
        $offreAutreMission = $this->creneau($this->mission('Autre mission', 'PONCTUELLE', true), now()->addDays(5), 3);

        $this->actingAs($compte)->post(route('missions.inscrire', $this->ponctuelle), ['offre' => $offreAutreMission])
            ->assertSessionHasErrors('engagement');
        $this->assertSame(0, DB::table('engagement')->where('idbenevole', $this->idBenevole($compte))->count());
    }

    public function test_linscription_est_refusee_sans_connexion_ni_profil_benevole(): void
    {
        $this->post(route('missions.inscrire', $this->ponctuelle), ['offre' => $this->creneauLibre])->assertRedirect('/connexion');

        $this->actingAs($this->compte('sans-profil@example.test', 'Sans', false))
            ->post(route('missions.inscrire', $this->ponctuelle), ['offre' => $this->creneauLibre])->assertForbidden();
    }

    public function test_linscription_directe_est_refusee_sur_une_mission_reguliere(): void
    {
        $compte = $this->compte();
        $offre = (int) DB::table('offre_mission')->where('idmission', $this->reguliere)->value('idoffremission');

        $this->actingAs($compte)->post(route('missions.inscrire', $this->reguliere), ['offre' => $offre])
            ->assertSessionHasErrors('engagement');
    }

    // ----- US : se porter volontaire par message -----

    public function test_un_benevole_propose_son_aide_par_message(): void
    {
        $compte = $this->compte();

        $this->actingAs($compte)->post(route('missions.candidater', $this->reguliere), ['message' => 'Bonjour, je souhaite animer des ateliers.'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');

        $idBenevole = $this->idBenevole($compte);
        $conversation = DB::table('conversation')->first();
        $this->assertSame($idBenevole, (int) $conversation->idbenevole);
        $this->assertSame(1, (int) $conversation->idassociation);
        $this->assertSame(1, (int) $conversation->adh_idadhesionmembre);

        $engagement = DB::table('engagement')->where('idbenevole', $idBenevole)->first();
        $candidature = DB::table('candidature')->where('idengagement', $engagement->idengagement)->first();
        $this->assertSame('EN_COURS', $candidature->statut);
        $this->assertSame((int) $conversation->idconversation, (int) $candidature->idconversation);
        $this->assertSame(0, DB::table('inscription')->where('idengagement', $engagement->idengagement)->count());

        $message = DB::table('message')->first();
        $this->assertSame($compte->idcompte, (int) $message->idcompte);
        $this->assertSame('Bonjour, je souhaite animer des ateliers.', $message->contenue);
    }

    public function test_le_message_est_obligatoire_et_limite(): void
    {
        $compte = $this->compte();

        $this->actingAs($compte)->post(route('missions.candidater', $this->reguliere), ['message' => '   '])
            ->assertSessionHasErrors('message');
        $this->actingAs($compte)->post(route('missions.candidater', $this->reguliere), ['message' => str_repeat('a', 2001)])
            ->assertSessionHasErrors('message');

        $this->assertSame(0, DB::table('candidature')->count());
    }

    public function test_on_ne_peut_pas_postuler_deux_fois_a_la_meme_mission(): void
    {
        $compte = $this->compte();
        $this->actingAs($compte)->post(route('missions.candidater', $this->reguliere), ['message' => 'Premier message']);
        $this->actingAs($compte)->post(route('missions.candidater', $this->reguliere), ['message' => 'Second message'])
            ->assertSessionHasErrors('engagement');

        $this->assertSame(1, DB::table('candidature')->count());
        $this->assertSame(1, DB::table('conversation')->count());
        $this->assertSame(1, DB::table('message')->count());
    }

    public function test_le_formulaire_de_message_est_visible_sur_la_mission_reguliere(): void
    {
        $this->actingAs($this->compte())->get(route('missions.show', ['mission' => $this->reguliere, 'lieu' => 1]))
            ->assertOk()->assertSee('Proposer mon aide')->assertSee('Envoyer mon message');
    }

    public function test_le_benevole_sait_si_son_message_est_transmis_ou_doit_etre_examine(): void
    {
        $page = route('missions.show', ['mission' => $this->reguliere, 'lieu' => 1]);
        $envoi = ['lieu' => 1, 'message' => 'Bonjour, je propose mon aide.'];

        // Mission ordinaire : le message part directement à l'association.
        $this->actingAs($this->compte())->get($page)->assertOk()->assertDontSee('après examen de votre candidature');
        $this->followingRedirects()->post(route('missions.candidater', $this->reguliere), $envoi)->assertOk()
            ->assertSee('Votre message a été transmis')->assertSee('L’association vous répondra')
            ->assertDontSee('avant sa transmission');

        // Mission sensible : Benevolt examine la candidature avant de la transmettre.
        DB::table('candidature')->delete();
        DB::table('mission')->where('idmission', $this->reguliere)->update(['sensible' => true]);
        $this->get($page)->assertOk()->assertSee('après examen de votre candidature par Benevolt');
        $this->followingRedirects()->post(route('missions.candidater', $this->reguliere), $envoi)->assertOk()
            ->assertSee('Votre candidature est enregistrée.')
            ->assertSee('doit être examinée par Benevolt avant sa transmission à l’association')
            ->assertDontSee('Votre message a été transmis')->assertDontSee('L’association vous répondra');
        $this->assertNull(DB::table('candidature')->value('date_transmise'));

        // Une fois transmise, la candidature n'est plus annoncée comme à examiner.
        DB::table('candidature')->update(['date_transmise' => now()]);
        $this->get($page)->assertOk()->assertSee('L’association vous répondra')->assertDontSee('doit être examinée');
    }

    public function test_la_candidature_est_refusee_sans_connexion_et_sur_une_mission_a_inscription_directe(): void
    {
        $this->post(route('missions.candidater', $this->reguliere), ['message' => 'Bonjour'])->assertRedirect('/connexion');

        $this->actingAs($this->compte())->post(route('missions.candidater', $this->ponctuelle), ['message' => 'Bonjour'])
            ->assertSessionHasErrors('engagement');
        $this->assertSame(0, DB::table('candidature')->count());
    }
}
