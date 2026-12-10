<?php

namespace Tests\Feature;

use App\Models\Compte;
use App\Services\InscrireAssociation;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InscriptionAssociationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        \Tests\Support\SchemaMedias::creer();

        Schema::create('domaine', function (Blueprint $table) {
            $table->string('codedomaine', 40)->primary();
            $table->string('libelle')->nullable();
        });
        Schema::create('lieu', function (Blueprint $table) {
            $table->increments('idlieu');
            $table->string('ville')->nullable();
            $table->string('codepostal', 5)->nullable();
            $table->string('rue')->nullable();
        });
        Schema::create('compte', function (Blueprint $table) {
            $table->increments('idcompte');
            $table->string('nom', 150);
            $table->string('prenom', 150);
            $table->string('emailconnexion', 254)->unique();
            $table->timestamp('creele');
            $table->boolean('emailvalide')->nullable();
            $table->string('statut', 50)->nullable();
            $table->string('motdepassehache')->nullable();
        });
        Schema::create('association', function (Blueprint $table) {
            $table->increments('idassociation');
            $table->string('codedomaine', 40);
            $table->unsignedInteger('idlieu');
            $table->string('nom', 150);
            $table->string('numerornaousiren', 10);
            $table->string('emailcontact', 254)->nullable();
            $table->string('statutverification')->nullable();
            $table->timestamp('dateverification')->nullable();
            $table->foreign('codedomaine')->references('codedomaine')->on('domaine');
            $table->foreign('idlieu')->references('idlieu')->on('lieu');
        });
        Schema::create('adhesion_membre', function (Blueprint $table) {
            $table->increments('idadhesionmembre');
            $table->unsignedInteger('idcompte');
            $table->unsignedInteger('idassociation');
            $table->string('role', 50)->nullable();
            $table->boolean('actif')->nullable();
            $table->foreign('idcompte')->references('idcompte')->on('compte');
            $table->foreign('idassociation')->references('idassociation')->on('association');
        });
        Schema::create('benevole', function (Blueprint $table) {
            $table->increments('idbenevole');
            $table->unsignedInteger('idcompte');
        });
        Schema::create('administrateur', function (Blueprint $table) {
            $table->increments('idadministrateur');
            $table->unsignedInteger('idcompte');
        });
        DB::table('domaine')->insert(['codedomaine' => 'SOLIDARITE', 'libelle' => 'Solidarité']);
        (require base_path('database/migrations/2026_12_09_000001_create_administration_tables.php'))->up();
        // Ces tests historiques couvrent le parcours sans contrôle manuel ; le parcours contrôlé est testé séparément.
        DB::table('parametre_plateforme')->where('id', 1)->update(['validation_associations' => false]);
    }

    private function donnees(array $overrides = []): array
    {
        return array_merge([
            'rna' => 'W123456789', 'nom_association' => 'Ensemble pour demain', 'codedomaine' => 'SOLIDARITE',
            'ville' => 'Annecy', 'codepostal' => '74000', 'rue' => '10 rue des Fleurs',
            'prenom' => 'Camille', 'nom' => 'Martin', 'email' => 'camille@example.test',
            'password' => 'Association!2026', 'password_confirmation' => 'Association!2026', 'representant' => '1',
        ], $overrides);
    }

    private function inscrire(array $overrides = [])
    {
        return $this->from('/inscription/association')->post('/inscription/association', $this->donnees($overrides));
    }

    private function assertAucuneInscription(): void
    {
        foreach (['compte', 'association', 'lieu', 'adhesion_membre'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertGuest();
    }

    public function test_le_formulaire_est_accessible_et_affiche_les_domaines(): void
    {
        $this->get('/inscription/association')->assertOk()->assertSee('Numéro RNA')->assertSee('Solidarité')
            ->assertSee('autocomplete="new-password"', false)->assertSee('name="_token"', false);
    }

    public function test_la_creation_enregistre_toutes_les_relations_et_connecte_le_representant(): void
    {
        $this->inscrire()->assertRedirect('/espace-asso')->assertSessionHas('status')->assertSessionHas('espace', 'association');
        foreach (['compte', 'association', 'lieu', 'adhesion_membre'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        $compte = Compte::firstOrFail();
        $this->assertAuthenticatedAs($compte);
        $this->assertSame('ACTIF', $compte->statut);
        $this->assertFalse($compte->emailvalide);
        $this->assertSame('bcrypt', Hash::info($compte->motdepassehache)['algoName']);
        $this->assertTrue(Hash::driver('bcrypt')->check('Association!2026', $compte->motdepassehache));
        $this->assertArrayNotHasKey('motdepassehache', $compte->toArray());
        $association = $compte->associations()->firstOrFail();
        $this->assertSame('W123456789', $association->numerornaousiren);
        $this->assertSame('VERIFIEE', $association->statutverification);
        $this->assertSame('ADMINISTRATEUR', $association->pivot->role);
        $this->assertTrue((bool) $association->pivot->actif);
        $this->assertSame('Annecy', $association->lieu->ville);
        $this->assertDatabaseCount('administrateur', 0);
        $this->assertDatabaseCount('benevole', 0);
        $this->get('/espace-asso')->assertOk()->assertSee('Ensemble pour demain')->assertSee('W123456789');
        $this->get('/espace-benevole')->assertForbidden();
    }

    public function test_un_compte_cree_peut_se_reconnecter_a_espace_asso(): void
    {
        $this->inscrire()->assertRedirect('/espace-asso');
        $this->post('/deconnexion')->assertRedirect('/connexion');
        $this->post('/connexion', ['email' => 'camille@example.test', 'password' => 'Association!2026', 'espace' => 'association'])
            ->assertRedirect('/espace-asso');
        $this->assertAuthenticated();
    }

    public function test_les_valeurs_sont_normalisees_et_les_champs_facultatifs_peuvent_etre_absents(): void
    {
        $this->inscrire(['rna' => ' w123456789 ', 'email' => ' CAMILLE@EXAMPLE.TEST ', 'rue' => null])
            ->assertRedirect('/espace-asso');
        $this->assertDatabaseHas('compte', ['emailconnexion' => 'camille@example.test']);
        $this->assertDatabaseHas('association', ['numerornaousiren' => 'W123456789']);
        $this->assertDatabaseHas('lieu', ['rue' => null]);
    }

    public function test_un_rna_invalide_ou_un_siren_est_refuse(): void
    {
        foreach (['123456789', 'W123', 'X123456789', 'W12345678A', 'W1234567890'] as $rna) {
            $this->inscrire(['rna' => $rna])->assertSessionHasErrors('rna');
            $this->assertAucuneInscription();
        }
    }

    public function test_les_champs_obligatoires_sont_verifies_cote_serveur(): void
    {
        $this->post('/inscription/association', [])->assertSessionHasErrors([
            'rna', 'nom_association', 'codedomaine', 'ville', 'codepostal', 'nom', 'prenom', 'email', 'password', 'representant',
        ]);
        $this->assertAucuneInscription();
    }

    public function test_un_domaine_inconnu_est_refuse(): void
    {
        $this->inscrire(['codedomaine' => 'INCONNU'])->assertSessionHasErrors('codedomaine');
        $this->assertAucuneInscription();
    }

    public function test_le_code_postal_et_email_sont_valides(): void
    {
        $this->inscrire(['codepostal' => '7400', 'email' => 'invalide'])->assertSessionHasErrors(['codepostal', 'email']);
        $this->assertAucuneInscription();
    }

    public function test_un_mot_de_passe_faible_est_refuse(): void
    {
        foreach (['Court!2a', 'sansmajuscule!2026', 'SANSMINUSCULE!2026', 'SansChiffre!!!!!', 'SansSymbole2026'] as $password) {
            $this->inscrire(['password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('password');
            $this->assertAucuneInscription();
        }
    }

    public function test_un_mot_de_passe_multioctet_depasse_la_limite_bcrypt_est_refuse(): void
    {
        $password = str_repeat('é', 35).'Aa1!';
        $this->inscrire(['password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('password');
        $this->assertAucuneInscription();
    }

    public function test_la_confirmation_est_obligatoire_et_les_mots_de_passe_ne_sont_pas_reaffiches(): void
    {
        $this->inscrire(['password_confirmation' => 'AutreSecret!2026'])->assertSessionHasErrors('password')
            ->assertSessionMissing('_old_input.password')->assertSessionMissing('_old_input.password_confirmation')
            ->assertSessionHasInput('rna', 'W123456789');
        $this->get('/inscription/association')->assertOk()->assertDontSee('Association!2026')->assertDontSee('AutreSecret!2026');
        $this->assertAucuneInscription();
    }

    public function test_la_confirmation_de_representation_est_obligatoire(): void
    {
        $this->inscrire(['representant' => '0'])->assertSessionHasErrors('representant');
        $this->assertAucuneInscription();
    }

    public function test_une_association_existante_ne_peut_pas_etre_revendiquee_par_un_autre_compte(): void
    {
        $this->inscrire()->assertRedirect('/espace-asso');
        $this->post('/deconnexion');
        $this->inscrire(['email' => 'autre@example.test', 'rna' => ' w123456789 '])->assertSessionHasErrors('rna');
        foreach (['compte', 'association', 'lieu', 'adhesion_membre'] as $table) {
            $this->assertDatabaseCount($table, 1);
        }
        $this->assertGuest();
    }

    public function test_un_email_existant_est_refuse_meme_avec_une_autre_casse(): void
    {
        $compte = new Compte;
        $compte->forceFill(['nom' => 'Existant', 'prenom' => 'Compte', 'emailconnexion' => 'Camille@Example.Test', 'creele' => now(), 'statut' => 'ACTIF'])->save();
        $this->inscrire()->assertSessionHasErrors('email');
        $this->assertDatabaseCount('compte', 1);
        foreach (['association', 'lieu', 'adhesion_membre'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertGuest();
    }

    public function test_une_erreur_d_ecriture_annule_toute_la_creation(): void
    {
        Schema::drop('adhesion_membre');
        try {
            app(InscrireAssociation::class)->handle($this->donnees());
            $this->fail('Une erreur SQL était attendue.');
        } catch (QueryException $e) {
            foreach (['compte', 'association', 'lieu'] as $table) {
                $this->assertDatabaseCount($table, 0);
            }
        }
    }

    public function test_les_champs_de_privileges_envoyes_ne_sont_pas_utilises(): void
    {
        $this->inscrire(['statut' => 'SUSPENDU', 'role' => 'REFERENT', 'actif' => false, 'idcompte' => 999, 'idlieu' => 999,
            'statutverification' => 'VERIFIEE', 'idadministrateur' => 999])->assertRedirect('/espace-asso');
        $this->assertDatabaseHas('compte', ['statut' => 'ACTIF']);
        $this->assertDatabaseHas('association', ['statutverification' => 'VERIFIEE']);
        $this->assertDatabaseHas('adhesion_membre', ['role' => 'ADMINISTRATEUR', 'actif' => true]);
        $this->assertDatabaseCount('administrateur', 0);
    }

    public function test_la_session_est_renouvelee_et_les_redirections_externes_sont_ignorees(): void
    {
        $this->withSession(['url.intended' => 'https://example.test/ailleurs']);
        $avant = session()->getId();
        $this->inscrire()->assertRedirect('/espace-asso')->assertSessionMissing('url.intended');
        $this->assertNotSame($avant, session()->getId());
    }

    public function test_un_utilisateur_connecte_ne_peut_pas_s_inscrire_a_nouveau(): void
    {
        $this->inscrire();
        $this->get('/inscription/association')->assertRedirect('/tableau-de-bord');
        $this->inscrire(['rna' => 'W987654321'])->assertRedirect('/tableau-de-bord');
        $this->assertDatabaseCount('association', 1);
    }

    public function test_le_post_sans_jeton_csrf_est_refuse(): void
    {
        $this->app->instance('env', 'production');
        $this->inscrire()->assertStatus(419);
        $this->assertAucuneInscription();
    }

    public function test_les_soumissions_repetees_sont_limitees(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->inscrire(['rna' => 'invalide'])->assertSessionHasErrors('rna');
        }
        $this->inscrire()->assertStatus(429);
        $this->assertAucuneInscription();
    }

    public function test_inscription_est_accessible_depuis_la_passerelle_de_connexion(): void
    {
        $this->get('/')->assertOk()->assertSee(route('login'), false)->assertDontSee(route('association.register'), false);
        $this->get('/connexion?espace=association')->assertOk()->assertSee(route('association.register'), false);
    }
}
