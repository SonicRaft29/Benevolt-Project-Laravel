<?php

namespace Tests\Feature;

use App\Models\Compte;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ConnexionTest extends TestCase
{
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
            $table->string('statut')->nullable();
            $table->string('motdepassehache')->nullable();
        });
        Schema::create('benevole', function (Blueprint $table) {
            $table->increments('idbenevole');
            $table->unsignedInteger('idcompte');
            $table->integer('idlieu')->nullable();
            $table->boolean('diponible')->nullable();
            foreach (['telephone', 'photo', 'presentation', 'motivation'] as $champ) {
                $table->text($champ)->nullable();
            }
        });
        Schema::create('lieu', function (Blueprint $table) {
            $table->increments('idlieu');
            foreach (['ville', 'codepostal', 'rue'] as $champ) {
                $table->string($champ)->nullable();
            }
        });
        foreach (['domaine' => 'codedomaine', 'type_activite' => 'codeactivite'] as $table => $code) {
            Schema::create($table, function (Blueprint $table) use ($code) {
                $table->string($code)->primary();
                $table->string('libelle');
            });
        }
        \Tests\Support\SchemaProfil::creer();
        Schema::create('administrateur', function (Blueprint $table) {
            $table->increments('idadministrateur');
            $table->unsignedInteger('idcompte');
            $table->string('service')->nullable();
        });
        Schema::create('association', function (Blueprint $table) {
            $table->increments('idassociation');
            $table->string('nom');
            $table->string('statutverification')->default('VERIFIEE');
        });
        Schema::create('adhesion_membre', function (Blueprint $table) {
            $table->increments('idadhesionmembre');
            $table->unsignedInteger('idcompte');
            $table->unsignedInteger('idassociation');
            $table->string('role')->nullable();
            $table->boolean('actif')->nullable();
        });
    }

    private function compte(string $espace = 'benevole', array $attributes = []): Compte
    {
        $compte = new Compte;
        $compte->forceFill(array_merge([
            'nom' => 'Martin', 'prenom' => 'Camille', 'emailconnexion' => 'camille@example.test',
            'creele' => now(), 'statut' => 'ACTIF', 'motdepassehache' => Hash::make('MotDePasseTest!'),
        ], $attributes))->save();

        if ($espace === 'benevole') {
            DB::table('benevole')->insert(['idcompte' => $compte->idcompte]);
        } elseif ($espace === 'personnel') {
            DB::table('administrateur')->insert(['idcompte' => $compte->idcompte, 'service' => 'Diffusion']);
        } elseif ($espace === 'association') {
            $id = DB::table('association')->insertGetId(['nom' => 'Association solidaire']);
            DB::table('adhesion_membre')->insert([
                'idcompte' => $compte->idcompte, 'idassociation' => $id,
                'role' => 'ADMINISTRATEUR', 'actif' => true,
            ]);
        }

        return $compte;
    }

    private function connexion(array $data = [])
    {
        return $this->from('/connexion')->post('/connexion', array_merge([
            'email' => 'camille@example.test', 'password' => 'MotDePasseTest!', 'espace' => 'benevole',
        ], $data));
    }

    public function test_le_formulaire_est_accessible_et_permet_de_choisir_espace_association(): void
    {
        $this->get('/connexion?espace=association')->assertOk()->assertViewHas('espace', 'association')
            ->assertSee('autocomplete="current-password"', false);
    }

    public function test_la_passerelle_propose_les_trois_profils_et_les_deux_inscriptions(): void
    {
        $this->get('/connexion')->assertOk()
            ->assertSee('value="benevole"', false)->assertSee('value="association"', false)
            ->assertSee('value="personnel"', false)
            ->assertSee('href="'.route('inscription').'"', false)
            ->assertSee('href="'.route('association.register').'"', false)
            ->assertSee('Les comptes des services internes ne sont pas ouverts à l’inscription publique.');
        $this->get('/connexion?espace=personnel')->assertOk()->assertViewHas('espace', 'personnel');
        $this->get('/connexion?espace=inconnu')->assertOk()->assertViewHas('espace', 'benevole');
    }

    public function test_la_navigation_passe_par_la_connexion_sur_accueil_et_les_pages_communes(): void
    {
        foreach (['/', '/inscription'] as $url) {
            $page = $this->get($url)->assertOk();
            // Seule la navigation est concernée : l’inscription reste accessible depuis la passerelle.
            $dom = new \DOMDocument;
            @$dom->loadHTML($page->getContent());
            $xpath = new \DOMXPath($dom);
            $links = $xpath->query('//header//a[@href]');
            $loginLinks = 0;
            foreach ($links as $link) {
                $href = $link->getAttribute('href');
                $this->assertNotContains($href, [route('inscription'), route('association.register')]);
                if ($href === route('login')) {
                    $loginLinks++;
                }
            }
            $this->assertGreaterThan(0, $loginLinks);
        }
    }

    public function test_un_membre_du_personnel_retrouve_son_service_et_son_espace(): void
    {
        $compte = $this->compte('personnel');
        $this->connexion(['espace' => 'personnel'])->assertRedirect('/espace-personnel')
            ->assertSessionHas('espace', 'personnel');
        $this->assertAuthenticatedAs($compte);
        $this->get('/tableau-de-bord')->assertRedirect('/espace-personnel');
        $this->get('/espace-personnel')->assertOk()->assertSee('Bonjour Camille')->assertSee('Diffusion');
        $this->get('/espace-benevole')->assertForbidden();
        $this->get('/espace-asso')->assertForbidden();
    }

    public function test_le_personnel_est_retrouve_meme_sans_espace_en_session(): void
    {
        $this->actingAs($this->compte('personnel'))->get('/tableau-de-bord')->assertRedirect('/espace-personnel');
    }

    public function test_un_benevole_ou_un_administrateur_associatif_ne_devient_pas_personnel_en_choisissant_ce_profil(): void
    {
        $compte = $this->compte('association');
        DB::table('benevole')->insert(['idcompte' => $compte->idcompte]);
        $this->connexion(['espace' => 'personnel', 'service' => 'Diffusion', 'idadministrateur' => 1])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($compte)->get('/espace-personnel')->assertForbidden();
        $this->assertSame(0, DB::table('administrateur')->count());
    }

    public function test_un_compte_personnel_suspendu_ou_un_mauvais_mot_de_passe_est_refuse(): void
    {
        $compte = $this->compte('personnel');
        $this->connexion(['espace' => 'personnel', 'password' => 'Incorrect!'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $compte->statut = 'SUSPENDU';
        $compte->save();
        $this->connexion(['espace' => 'personnel'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($compte)->get('/espace-personnel')->assertForbidden();
    }

    public function test_un_acces_personnel_revoque_est_refuse_meme_avec_une_session_ouverte(): void
    {
        $this->actingAs($this->compte('personnel'));
        DB::table('administrateur')->delete();
        $this->get('/espace-personnel')->assertForbidden();
    }

    public function test_le_service_affiche_est_echappe_et_les_erreurs_conservent_le_profil_sans_le_mot_de_passe(): void
    {
        $compte = $this->compte('personnel');
        $this->connexion(['espace' => 'personnel', 'password' => 'Incorrect!'])->assertSessionHasInput('espace', 'personnel')
            ->assertSessionMissing('_old_input.password');
        $this->get('/connexion')->assertOk()->assertSee('value="personnel" checked', false);
        DB::table('administrateur')->update(['service' => '<script>alert(1)</script>']);
        $this->actingAs($compte)->get('/espace-personnel')->assertOk()->assertSee('<script>alert(1)</script>')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_un_benevole_se_connecte_avec_bcrypt_et_retrouve_son_tableau_de_bord(): void
    {
        $compte = $this->compte();
        $this->assertSame('bcrypt', Hash::info($compte->motdepassehache)['algoName']);
        $this->connexion()->assertRedirect('/espace-benevole')->assertSessionHas('espace', 'benevole');
        $this->assertAuthenticatedAs($compte);
        $this->get('/espace-benevole')->assertOk()->assertSee('Bonjour Camille')->assertSee('camille@example.test');
    }

    public function test_un_membre_associatif_retrouve_uniquement_ses_associations_actives(): void
    {
        $compte = $this->compte('association');
        DB::table('association')->insert(['nom' => 'Association sans accès']);
        $this->connexion(['espace' => 'association'])->assertRedirect('/espace-asso');
        $this->assertAuthenticatedAs($compte);
        $this->get('/espace-asso')->assertOk()->assertSee('Association solidaire')->assertDontSee('Association sans accès');
    }

    public function test_email_est_insensible_a_la_casse(): void
    {
        $this->compte('benevole', ['emailconnexion' => 'Camille@Example.Test']);
        $this->connexion(['email' => '  CAMILLE@example.test  '])->assertRedirect('/espace-benevole');
    }

    public function test_un_mauvais_mot_de_passe_est_refuse_et_ne_reste_pas_dans_la_session(): void
    {
        $this->compte();
        $this->connexion(['password' => 'Incorrect!'])->assertRedirect('/connexion')->assertSessionHasErrors('email')
            ->assertSessionHasInput('email', 'camille@example.test')->assertSessionMissing('_old_input.password');
        $this->assertGuest();
    }

    public function test_un_email_inconnu_est_refuse(): void
    {
        $this->connexion()->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_un_compte_sans_mot_de_passe_est_refuse_sans_erreur_serveur(): void
    {
        $this->compte('benevole', ['motdepassehache' => null]);
        $this->connexion()->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_les_comptes_inactifs_sont_refuses(): void
    {
        $compte = $this->compte();
        $compte->update(['statut' => 'EN_ATTENTE']);
        $this->connexion()->assertRedirect('/inscription/attente');
        $this->assertGuest();
        foreach (['SUSPENDU', 'DESACTIVE', null] as $statut) {
            $compte->statut = $statut;
            $compte->save();
            $this->connexion()->assertSessionHasErrors('email');
            $this->assertGuest();
        }
    }

    public function test_un_benevole_ne_peut_pas_se_connecter_a_espace_association(): void
    {
        $this->compte();
        $this->connexion(['espace' => 'association'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_une_adhesion_inactive_ne_donne_pas_acces_a_espace_association(): void
    {
        $this->compte('association');
        DB::table('adhesion_membre')->update(['actif' => false]);
        $this->connexion(['espace' => 'association'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_un_compte_sans_profil_ne_peut_pas_se_connecter(): void
    {
        $this->compte('aucun');
        $this->connexion()->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_les_champs_sont_valides_cote_serveur(): void
    {
        $this->connexion(['email' => 'invalide', 'password' => '', 'espace' => 'administrateur'])
            ->assertSessionHasErrors(['email', 'password', 'espace']);
        $this->assertGuest();
    }

    public function test_les_tentatives_repetees_sont_limitees(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->connexion()->assertSessionHasErrors('email');
        }
        $this->connexion()->assertSessionHasErrors('email');
        $this->assertStringContainsString('Trop de tentatives.', session('errors')->first('email'));
    }

    public function test_une_connexion_regenere_la_session_et_ignore_une_redirection_vers_un_autre_espace(): void
    {
        $this->compte();
        $this->withSession(['url.intended' => '/espace-asso']);
        $avant = session()->getId();
        $this->connexion()->assertRedirect('/espace-benevole')->assertSessionMissing('url.intended');
        $this->assertNotSame($avant, session()->getId());
    }

    public function test_les_tableaux_de_bord_sont_proteges_pour_les_visiteurs(): void
    {
        foreach (['/tableau-de-bord', '/espace-benevole', '/espace-asso', '/espace-personnel'] as $url) {
            $this->get($url)->assertRedirect('/connexion');
        }
    }

    public function test_acces_direct_a_un_autre_espace_est_refuse(): void
    {
        $this->actingAs($this->compte())->get('/espace-asso')->assertForbidden();
    }

    public function test_un_membre_associatif_ne_peut_pas_ouvrir_le_tableau_benevole(): void
    {
        $this->actingAs($this->compte('association'))->get('/espace-benevole')->assertForbidden();
    }

    public function test_une_adhesion_revoquee_retire_acces_a_une_session_deja_ouverte(): void
    {
        $this->actingAs($this->compte('association'));
        DB::table('adhesion_membre')->update(['actif' => false]);
        $this->get('/espace-asso')->assertForbidden();
    }

    public function test_un_compte_suspendu_perd_acces_a_son_tableau(): void
    {
        $compte = $this->compte();
        $compte->statut = 'SUSPENDU';
        $compte->save();
        $this->actingAs($compte)->get('/espace-benevole')->assertForbidden();
    }

    public function test_un_utilisateur_connecte_est_redirige_depuis_le_formulaire(): void
    {
        $this->actingAs($this->compte('association'))->get('/connexion')->assertRedirect('/tableau-de-bord');
        $this->get('/tableau-de-bord')->assertRedirect('/espace-asso');
    }

    public function test_un_compte_avec_les_deux_profils_peut_choisir_son_espace(): void
    {
        $compte = $this->compte('association');
        DB::table('benevole')->insert(['idcompte' => $compte->idcompte]);
        $this->connexion(['espace' => 'association'])->assertRedirect('/espace-asso');
        $this->get('/tableau-de-bord')->assertRedirect('/espace-asso');
        $this->get('/espace-benevole')->assertOk();
        $this->get('/tableau-de-bord')->assertRedirect('/espace-benevole');
    }

    public function test_la_deconnexion_invalide_la_session(): void
    {
        $this->actingAs($this->compte())->withSession(['espace' => 'benevole', 'prive' => 'donnee']);
        $token = session()->token();
        $this->post('/deconnexion')->assertRedirect('/connexion')->assertSessionMissing('prive')->assertSessionMissing('espace');
        $this->assertGuest();
        $this->assertNotSame($token, session()->token());
        $this->get('/espace-benevole')->assertRedirect('/connexion');
    }

    public function test_la_deconnexion_ne_peut_pas_etre_declenchee_par_un_lien_get(): void
    {
        $this->get('/deconnexion')->assertStatus(405);
    }

    public function test_la_connexion_refuse_un_post_sans_jeton_csrf(): void
    {
        $this->app->instance('env', 'production');
        $this->connexion()->assertStatus(419);
        $this->assertGuest();
    }

    public function test_la_commande_enregistre_bcrypt_sans_activer_un_compte(): void
    {
        $compte = $this->compte('benevole', ['statut' => 'EN_ATTENTE', 'motdepassehache' => null]);
        $this->artisan('compte:mot-de-passe', ['email' => 'camille@example.test'])
            ->expectsQuestion('Nouveau mot de passe (au moins 8 caractères, au plus 72 octets)', 'NouveauSecret!')
            ->expectsQuestion('Confirmez le mot de passe', 'NouveauSecret!')->assertSuccessful();
        $compte->refresh();
        $this->assertTrue(Hash::driver('bcrypt')->check('NouveauSecret!', $compte->motdepassehache));
        $this->assertSame('EN_ATTENTE', $compte->statut);
    }

    public function test_la_commande_refuse_une_confirmation_differente(): void
    {
        $compte = $this->compte();
        $avant = $compte->motdepassehache;
        $this->artisan('compte:mot-de-passe', ['email' => 'camille@example.test'])
            ->expectsQuestion('Nouveau mot de passe (au moins 8 caractères, au plus 72 octets)', 'NouveauSecret!')
            ->expectsQuestion('Confirmez le mot de passe', 'AutreSecret!')->assertFailed();
        $this->assertSame($avant, $compte->fresh()->motdepassehache);
    }
}
