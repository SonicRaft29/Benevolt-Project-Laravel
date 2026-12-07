<?php

namespace Tests\Feature;

use App\Models\Benevole;
use App\Models\Compte;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilBenevoleTest extends TestCase
{
    private int $numero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Storage::fake('local');

        Schema::create('compte', function (Blueprint $table) {
            $table->increments('idcompte');
            $table->string('nom');
            $table->string('prenom');
            $table->string('emailconnexion')->unique();
            $table->string('statut');
            $table->string('motdepassehache')->nullable();
            $table->timestamp('creele');
        });
        Schema::create('lieu', function (Blueprint $table) {
            $table->increments('idlieu');
            $table->string('rue')->nullable();
            $table->string('ville')->nullable();
            $table->string('codepostal', 5)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
        });
        Schema::create('benevole', function (Blueprint $table) {
            $table->increments('idbenevole');
            $table->unsignedInteger('idcompte');
            $table->unsignedInteger('idlieu')->nullable();
            $table->string('telephone', 10)->nullable();
            $table->text('photo')->nullable();
            $table->text('presentation')->nullable();
            $table->text('motivation')->nullable();
            $table->boolean('diponible')->nullable();
            $table->foreign('idcompte')->references('idcompte')->on('compte');
            $table->foreign('idlieu')->references('idlieu')->on('lieu');
        });
        Schema::create('domaine', function (Blueprint $table) {
            $table->string('codedomaine')->primary();
            $table->string('libelle');
        });
        Schema::create('type_activite', function (Blueprint $table) {
            $table->string('codeactivite')->primary();
            $table->string('libelle');
        });
        Schema::create('preferer_domaine', function (Blueprint $table) {
            $table->unsignedInteger('idbenevole');
            $table->string('codedomaine');
            $table->primary(['idbenevole', 'codedomaine']);
            $table->foreign('idbenevole')->references('idbenevole')->on('benevole');
            $table->foreign('codedomaine')->references('codedomaine')->on('domaine');
        });
        Schema::create('preferer_activite', function (Blueprint $table) {
            $table->unsignedInteger('idbenevole');
            $table->string('codeactivite');
            $table->primary(['idbenevole', 'codeactivite']);
            $table->foreign('idbenevole')->references('idbenevole')->on('benevole');
            $table->foreign('codeactivite')->references('codeactivite')->on('type_activite');
        });
        Schema::create('disponibilite', function (Blueprint $table) {
            $table->increments('iddisponibilite');
            $table->unsignedInteger('idbenevole');
            $table->enum('jours', ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche']);
            $table->enum('periode', ['Matin', 'Apres-midi', 'Journee', 'Soiree']);
            $table->foreign('idbenevole')->references('idbenevole')->on('benevole');
        });
        Schema::create('association', function (Blueprint $table) {
            $table->increments('idassociation');
            $table->string('nom');
        });
        Schema::create('adhesion_membre', function (Blueprint $table) {
            $table->increments('idadhesionmembre');
            $table->unsignedInteger('idcompte');
            $table->unsignedInteger('idassociation');
            $table->boolean('actif');
            $table->string('role')->nullable();
        });
        DB::table('domaine')->insert([
            ['codedomaine' => 'ENVIRONNEMENT', 'libelle' => 'Environnement'],
            ['codedomaine' => 'SOLIDARITE', 'libelle' => 'Solidarité'],
        ]);
        DB::table('type_activite')->insert([
            ['codeactivite' => 'NETTOYAGE', 'libelle' => 'Nettoyage'],
            ['codeactivite' => 'ACCUEIL', 'libelle' => 'Accueil'],
        ]);
    }

    private function compte(bool $benevole = true): Compte
    {
        $compte = new Compte;
        $compte->forceFill(['prenom' => 'Camille', 'nom' => 'Martin', 'emailconnexion' => 'profil'.(++$this->numero).'@example.test', 'statut' => 'ACTIF', 'creele' => now()])->save();
        if ($benevole) {
            $compte->benevole()->create(['diponible' => true]);
        }

        return $compte;
    }

    private function donnees(array $overrides = []): array
    {
        return array_merge([
            'telephone' => '06 12 34 56 78', 'rue' => '12 rue des Fleurs', 'ville' => 'Annecy', 'codepostal' => '74000',
            'presentation' => 'J’aime la nature et les rencontres.', 'motivation' => 'Agir pour mon territoire.',
            'disponible' => '1', 'domaines' => ['ENVIRONNEMENT'], 'activites' => ['NETTOYAGE'],
            'disponibilites' => ['Lundi|Matin', 'Samedi|Journee'],
        ], $overrides);
    }

    private function enregistrer(Compte $compte, array $overrides = [])
    {
        return $this->actingAs($compte)->from('/mon-profil')->put('/mon-profil', $this->donnees($overrides));
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl6zAAAAABJRU5ErkJggg==');
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('portrait.png', $this->png());
    }

    private function anciennePhoto(Benevole $benevole): string
    {
        $path = 'profils-benevoles/'.$benevole->idbenevole.'/ancienne.png';
        Storage::disk('local')->put($path, $this->png());
        $benevole->update(['photo' => $path]);

        return $path;
    }

    public function test_un_visiteur_est_redirige_vers_la_connexion(): void
    {
        $this->get('/mon-profil')->assertRedirect('/connexion');
        $this->put('/mon-profil', $this->donnees())->assertRedirect('/connexion');
    }

    public function test_le_profil_et_le_lien_du_tableau_de_bord_sont_accessibles(): void
    {
        $this->actingAs($this->compte())->get('/mon-profil')->assertOk()->assertSee('Quelques mots sur vous')
            ->assertSee('Environnement')->assertSee('Nettoyage')->assertSee('Après-midi')
            ->assertSee('enctype="multipart/form-data"', false);
        $this->get('/espace-benevole')->assertOk()->assertSee(route('benevole.profile.edit'), false);
    }

    public function test_le_profil_complet_et_ses_relations_sont_enregistres_et_reaffiches(): void
    {
        $compte = $this->compte();
        $this->enregistrer($compte)->assertRedirect('/mon-profil')->assertSessionHas('status');
        $profil = $compte->benevole()->firstOrFail();
        $this->assertSame('0612345678', $profil->telephone);
        $this->assertSame('J’aime la nature et les rencontres.', $profil->presentation);
        $this->assertSame('Agir pour mon territoire.', $profil->motivation);
        $this->assertTrue($profil->diponible);
        $this->assertSame('Annecy', $profil->lieu->ville);
        $this->assertSame(['ENVIRONNEMENT'], $profil->domainesPreferes->pluck('codedomaine')->all());
        $this->assertSame(['NETTOYAGE'], $profil->activitesPreferees->pluck('codeactivite')->all());
        $this->assertCount(2, $profil->disponibilites);
        $this->get('/mon-profil')->assertOk()->assertSee('0612345678')->assertSee('12 rue des Fleurs')->assertSee('Agir pour mon territoire.');
    }

    public function test_le_telephone_international_francais_est_normalise(): void
    {
        $compte = $this->compte();
        $this->enregistrer($compte, ['telephone' => '+33 6 12 34 56 78'])->assertSessionHasNoErrors();
        $this->assertSame('0612345678', $compte->benevole()->first()->telephone);
    }

    public function test_les_preferences_et_creneaux_sont_remplaces_sans_doublons(): void
    {
        $compte = $this->compte();
        $this->enregistrer($compte);
        $data = ['domaines' => ['SOLIDARITE'], 'activites' => ['ACCUEIL'], 'disponibilites' => ['Mardi|Apres-midi']];
        $this->enregistrer($compte, $data)->assertSessionHasNoErrors();
        $this->enregistrer($compte, $data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('preferer_domaine', 1);
        $this->assertDatabaseCount('preferer_activite', 1);
        $this->assertDatabaseCount('disponibilite', 1);
        $this->assertDatabaseHas('disponibilite', ['jours' => 'Mardi', 'periode' => 'Apres-midi']);
        $this->assertDatabaseCount('lieu', 1);
    }

    public function test_les_champs_facultatifs_et_les_choix_peuvent_etre_effaces(): void
    {
        $compte = $this->compte();
        $this->enregistrer($compte);
        $this->enregistrer($compte, ['telephone' => null, 'rue' => null, 'ville' => null, 'codepostal' => null,
            'presentation' => null, 'motivation' => null, 'domaines' => [], 'activites' => [], 'disponibilites' => [], 'disponible' => '0'])
            ->assertSessionHasNoErrors();
        $profil = $compte->benevole()->first();
        $this->assertNull($profil->idlieu);
        $this->assertNull($profil->telephone);
        $this->assertNull($profil->presentation);
        $this->assertFalse($profil->diponible);
        foreach (['preferer_domaine', 'preferer_activite', 'disponibilite'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_l_indisponibilite_temporaire_conserve_le_planning(): void
    {
        $compte = $this->compte();
        $this->enregistrer($compte, ['disponible' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse($compte->benevole()->first()->diponible);
        $this->assertDatabaseCount('disponibilite', 2);
    }

    public function test_une_adresse_partagee_n_est_pas_modifiee(): void
    {
        $compte = $this->compte();
        $autre = $this->compte();
        $id = DB::table('lieu')->insertGetId(['rue' => 'Ancienne rue', 'ville' => 'Chambéry', 'codepostal' => '73000']);
        Benevole::query()->update(['idlieu' => $id]);
        $this->enregistrer($compte)->assertSessionHasNoErrors();
        $this->assertNotSame($id, $compte->benevole()->first()->idlieu);
        $this->assertSame($id, $autre->benevole()->first()->idlieu);
        $this->assertDatabaseHas('lieu', ['idlieu' => $id, 'ville' => 'Chambéry', 'rue' => 'Ancienne rue']);
    }

    public function test_un_autre_benevole_ne_peut_pas_etre_modifie_par_identifiant_envoye(): void
    {
        $compte = $this->compte();
        $autre = $this->compte();
        $this->enregistrer($compte, ['idbenevole' => $autre->benevole->idbenevole, 'idcompte' => $autre->idcompte,
            'statut' => 'SUSPENDU', 'photo_url' => '../../.env'])->assertSessionHasNoErrors();
        $this->assertNull($autre->benevole()->first()->telephone);
        $this->assertNull($autre->benevole()->first()->photo);
        $this->assertSame('ACTIF', $compte->fresh()->statut);
        $this->assertSame('0612345678', $compte->benevole()->first()->telephone);
    }

    public function test_un_compte_sans_profil_benevole_ou_suspendu_est_refuse(): void
    {
        $sansProfil = $this->compte(false);
        $this->actingAs($sansProfil)->get('/mon-profil')->assertForbidden();
        $this->enregistrer($sansProfil)->assertForbidden();
        $suspendu = $this->compte();
        $suspendu->statut = 'SUSPENDU';
        $suspendu->save();
        $this->enregistrer($suspendu)->assertForbidden();
    }

    public function test_une_photo_est_stockee_et_servie_sans_lien_symbolique(): void
    {
        $compte = $this->compte();
        $this->enregistrer($compte, ['photo' => $this->photo()])->assertSessionHasNoErrors();
        $profil = $compte->benevole()->first();
        $this->assertNotNull($profil->cheminPhoto());
        Storage::disk('local')->assertExists($profil->photo);
        $response = $this->get(route('benevole.profile.photo', $profil));
        $response->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get('/mon-profil')->assertOk()->assertSee('Votre photo de profil');
    }

    public function test_le_remplacement_supprime_uniquement_l_ancienne_photo_apres_succes(): void
    {
        $compte = $this->compte();
        $ancienne = $this->anciennePhoto($compte->benevole);
        $this->enregistrer($compte, ['photo' => $this->photo()])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($ancienne);
        Storage::disk('local')->assertExists($compte->benevole()->first()->photo);
    }

    public function test_la_suppression_de_photo_et_la_conservation_sans_upload(): void
    {
        $compte = $this->compte();
        $ancienne = $this->anciennePhoto($compte->benevole);
        $this->enregistrer($compte)->assertSessionHasNoErrors();
        Storage::disk('local')->assertExists($ancienne);
        $this->assertSame($ancienne, $compte->benevole()->first()->photo);
        $this->enregistrer($compte, ['supprimer_photo' => '1'])->assertSessionHasNoErrors();
        $this->assertNull($compte->benevole()->first()->photo);
        Storage::disk('local')->assertMissing($ancienne);
    }

    public function test_une_photo_trop_volumineuse_ou_svg_est_refusee(): void
    {
        $compte = $this->compte();
        $grosse = UploadedFile::fake()->createWithContent('grosse.png', $this->png().str_repeat('x', 2 * 1024 * 1024));
        $this->enregistrer($compte, ['photo' => $grosse])->assertSessionHasErrors('photo');
        $svg = UploadedFile::fake()->createWithContent('portrait.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->enregistrer($compte, ['photo' => $svg])->assertSessionHasErrors('photo');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertNull($compte->benevole()->first()->telephone);
    }

    public function test_on_ne_peut_pas_remplacer_et_supprimer_la_photo_en_meme_temps(): void
    {
        $compte = $this->compte();
        $ancienne = $this->anciennePhoto($compte->benevole);
        $this->enregistrer($compte, ['photo' => $this->photo(), 'supprimer_photo' => '1'])->assertSessionHasErrors('photo');
        Storage::disk('local')->assertExists($ancienne);
        $this->assertSame($ancienne, $compte->benevole()->first()->photo);
    }

    public function test_une_erreur_sql_annule_les_modifications_et_nettoie_la_nouvelle_photo(): void
    {
        $compte = $this->compte();
        $ancienne = $this->anciennePhoto($compte->benevole);
        Schema::drop('preferer_activite');
        $this->enregistrer($compte, ['photo' => $this->photo()])->assertStatus(500);
        $profil = $compte->benevole()->first();
        $this->assertSame($ancienne, $profil->photo);
        $this->assertNull($profil->telephone);
        $this->assertDatabaseCount('lieu', 0);
        $this->assertDatabaseCount('preferer_domaine', 0);
        $this->assertSame([$ancienne], Storage::disk('local')->allFiles());
    }

    public function test_la_photo_est_interdite_aux_visiteurs_et_aux_autres_benevoles(): void
    {
        $compte = $this->compte();
        $this->anciennePhoto($compte->benevole);
        $url = route('benevole.profile.photo', $compte->benevole);
        $this->get($url)->assertRedirect('/connexion');
        $this->actingAs($this->compte())->get($url)->assertForbidden();
    }

    public function test_une_association_active_peut_consulter_la_photo(): void
    {
        $benevole = $this->compte();
        $this->anciennePhoto($benevole->benevole);
        $association = $this->compte(false);
        $id = DB::table('association')->insertGetId(['nom' => 'Ensemble']);
        DB::table('adhesion_membre')->insert(['idcompte' => $association->idcompte, 'idassociation' => $id, 'actif' => true, 'role' => 'REFERENT']);
        $this->actingAs($association)->get(route('benevole.profile.photo', $benevole->benevole))->assertOk();
    }

    public function test_un_chemin_de_photo_arbitraire_n_est_jamais_servi(): void
    {
        $compte = $this->compte();
        $compte->benevole->update(['photo' => '../../.env']);
        $this->actingAs($compte)->get(route('benevole.profile.photo', $compte->benevole))->assertNotFound();
    }

    public function test_les_coordonnees_et_les_textes_sont_valides_cote_serveur(): void
    {
        $this->enregistrer($this->compte(), ['telephone' => '123', 'codepostal' => 'ABC', 'presentation' => str_repeat('a', 2001)])
            ->assertSessionHasErrors(['telephone', 'codepostal', 'presentation']);
        $this->assertDatabaseCount('lieu', 0);
    }

    public function test_une_adresse_incomplete_est_refusee(): void
    {
        $this->enregistrer($this->compte(), ['ville' => null])->assertSessionHasErrors('ville');
        $this->assertDatabaseCount('lieu', 0);
    }

    public function test_les_choix_inconnus_ou_dupliques_sont_refuses(): void
    {
        $compte = $this->compte();
        $this->enregistrer($compte, ['domaines' => ['INCONNU'], 'activites' => ['INCONNU'], 'disponibilites' => ['Lundi|Nuit']])
            ->assertSessionHasErrors(['domaines.0', 'activites.0', 'disponibilites.0']);
        $this->enregistrer($compte, ['domaines' => ['ENVIRONNEMENT', 'ENVIRONNEMENT'], 'disponibilites' => ['Lundi|Matin', 'Lundi|Matin']])
            ->assertSessionHasErrors(['domaines.0', 'disponibilites.0']);
        $this->assertDatabaseCount('preferer_domaine', 0);
    }

    public function test_les_saisies_invalides_restent_visibles_sans_erreur_d_affichage(): void
    {
        $compte = $this->compte();
        $this->enregistrer($compte, ['telephone' => ['invalide'], 'domaines' => 'invalide'])->assertSessionHasErrors(['telephone', 'domaines']);
        $this->get('/mon-profil')->assertOk()->assertSee('Vérifiez les champs suivants')->assertSee('Agir pour mon territoire.');
    }

    public function test_la_presentation_est_affichee_comme_texte(): void
    {
        $compte = $this->compte();
        $this->enregistrer($compte, ['presentation' => '<script>alert(1)</script>'])->assertSessionHasNoErrors();
        $this->get('/mon-profil')->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_la_modification_sans_jeton_csrf_est_refusee(): void
    {
        $compte = $this->compte();
        $this->app->instance('env', 'production');
        $this->enregistrer($compte)->assertStatus(419);
        $this->assertNull($compte->benevole()->first()->telephone);
    }
}
