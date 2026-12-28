<?php

namespace Tests\Feature;

use App\Models\Abonnement;
use App\Models\Administrateur;
use App\Models\Association;
use App\Models\Benevole;
use App\Models\Compte;
use App\Models\Mission;
use App\Models\OffreMission;
use App\Models\ParametrePlateforme;
use App\Services\DroitsPublication;
use App\Services\ModerationMissions;
use App\Services\StatistiquesBenevolt;
use App\Services\ValidationInscriptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    private int $numero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        SchemaAdministration::creer();
        Notification::fake();
    }

    private function compte(array $data = []): Compte
    {
        $this->numero++;

        return Compte::create(array_merge([
            'nom' => 'Martin', 'prenom' => 'Camille', 'emailconnexion' => "compte{$this->numero}@example.test",
            'creele' => now(), 'statut' => 'ACTIF', 'emailvalide' => true, 'motdepassehache' => 'CompteTest!2026',
        ], $data));
    }

    private function personnel(string $service = 'Administration'): Compte
    {
        $compte = $this->compte();
        $admin = new Administrateur;
        $admin->forceFill(['idcompte' => $compte->idcompte, 'service' => $service])->save();

        return $compte;
    }

    private function association(?Compte $membre = null, array $data = []): Association
    {
        $association = Association::create(array_merge([
            'nom' => 'Association '.$this->numero, 'numerornaousiren' => 'W123456789', 'codedomaine' => 'SOLIDARITE',
            'idlieu' => 1, 'statutverification' => 'VERIFIEE',
        ], $data));
        if ($membre) {
            $membre->associations()->attach($association->idassociation, ['role' => 'ADMINISTRATEUR', 'actif' => true]);
        }

        return $association;
    }

    private function mission(Association $association, string $statut = 'PUBLIEE', bool $sensible = false): Mission
    {
        $mission = Mission::create([
            'idassociation' => $association->idassociation, 'idadhesionmembre' => 1, 'titre' => 'Nettoyage des berges',
            'description' => 'Protéger les berges du lac.', 'nature' => 'REGULIERE', 'modalitepresence' => 'PRESENTIEL',
            'sensible' => $sensible, 'statut' => $statut, 'creele' => now(), 'inscriptiondirecte' => false,
            'soumisele' => now(), 'publieele' => $statut === 'PUBLIEE' ? now() : null,
        ]);
        OffreMission::create(['idmission' => $mission->idmission, 'idlieu' => 1]);

        return $mission;
    }

    private function donneesMission(Association $association, array $overrides = []): array
    {
        return array_merge([
            'idassociation' => $association->idassociation, 'titre' => 'Collecte au siège', 'description' => 'Collecte de dons utiles.',
            'nature' => 'REGULIERE', 'modalitepresence' => 'PRESENTIEL', 'idlieu' => 1, 'statut' => 'EN_ATTENTE_MODERATION',
        ], $overrides);
    }

    private function abonnement(Association $association, string $code, array $overrides = []): void
    {
        Abonnement::create(array_merge([
            'idassociation' => $association->idassociation, 'codeformule' => $code, 'statut' => 'ACTIF',
            'debut' => today()->subDay(), 'fin' => today()->addYear(), 'reconduction_automatic' => false,
        ], $overrides));
    }

    public function test_un_visiteur_et_un_membre_associatif_ne_sont_pas_du_personnel(): void
    {
        $this->get('/administration')->assertRedirect('/connexion');
        $compte = $this->compte();
        $this->association($compte);
        $this->actingAs($compte)->get('/administration')->assertForbidden();
        $this->actingAs($compte)->post('/administration/personnel', [])->assertForbidden();
        $this->assertDatabaseCount('administrateur', 0);
    }

    public function test_les_services_sont_isoles_y_compris_par_acces_direct_aux_urls(): void
    {
        $routes = ['benevoles' => '/administration/benevoles', 'associations' => '/administration/associations', 'missions' => '/administration/missions',
            'juridique' => '/administration/juridique', 'abonnements' => '/administration/abonnements', 'parametres' => '/administration/parametres',
            'personnel' => '/administration/personnel', 'journal' => '/administration/journal', 'statistiques' => '/administration/statistiques'];
        foreach (array_keys(Administrateur::SERVICES) as $service) {
            $compte = $this->personnel($service);
            foreach ($routes as $droit => $url) {
                $reponse = $this->actingAs($compte)->get($url);
                $compte->peutAdministrer($droit) ? $reponse->assertOk() : $reponse->assertForbidden();
            }
        }
        $this->actingAs($this->personnel('Service inconnu'))->get('/administration/parametres')->assertForbidden();
    }

    public function test_statistiques_privees_et_actualisation_partagee_avec_desktop(): void
    {
        $service = new class extends StatistiquesBenevolt
        {
            public int $lectures = 0;

            protected function extraire(): array
            {
                return ['date' => '2026-12-28', 'controle' => [++$this->lectures, 0, 0, 0, null, 0]];
            }
        };
        $this->app->instance(StatistiquesBenevolt::class, $service);
        $url = '/administration/statistiques/donnees';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->compte())->getJson($url)->assertForbidden();
        foreach (['Engagement', 'Diffusion', 'Juridique', 'Comptabilite'] as $nom) {
            $this->actingAs($this->personnel($nom))->getJson($url)->assertForbidden();
            $this->get('/administration')->assertDontSee('/administration/statistiques');
        }
        $this->assertSame(0, $service->lectures);
        $admin = $this->personnel();
        $this->actingAs($admin)->get('/administration/statistiques')->assertOk()
            ->assertSeeInOrder(['Statistiques', 'Missions', 'Mises en relation', 'Participations', 'Abonnements et CA'])
            ->assertSee('statistiques.js')->assertSee('admin.css')->assertSee('statistiques.css');
        $response = $this->getJson($url)->assertOk()->assertJsonPath('controle.0', 1);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->travel(299)->seconds();
        $this->getJson($url)->assertJsonPath('controle.0', 1)->assertJsonPath('prochaineLecture', 1);
        $this->artisan('benevolt:statistiques')->assertSuccessful();
        $this->assertSame(1, $service->lectures);
        $this->travel(2)->seconds();
        $this->getJson($url)->assertJsonPath('controle.0', 2);
        $admin->update(['statut' => 'SUSPENDU']);
        $this->getJson($url)->assertForbidden();
    }

    public function test_un_personnel_suspendu_perd_son_acces_meme_avec_une_session_ouverte(): void
    {
        $personnel = $this->personnel();
        $this->actingAs($personnel)->get('/administration')->assertOk();
        $personnel->update(['statut' => 'SUSPENDU']);
        $this->get('/administration')->assertForbidden();
    }

    public function test_un_benevole_confirme_son_email_sans_contourner_la_validation_manuelle(): void
    {
        $this->post('/inscription', [
            'prenom' => 'Lina', 'nom' => 'Durand', 'email' => 'lina@example.test', 'password' => 'Benevole!2026',
            'password_confirmation' => 'Benevole!2026', 'majeur' => '1', 'conditions' => '1',
            'statut' => 'ACTIF', 'service' => 'Administration',
        ])->assertRedirect('/inscription/envoyee');
        $compte = Compte::where('emailconnexion', 'lina@example.test')->firstOrFail();
        $this->assertSame('EN_ATTENTE', $compte->validation->statut);
        $this->assertGuest();
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $compte->idcompte, 'hash' => sha1($compte->emailconnexion)]);
        $this->get($url)->assertOk()->assertSee('reste soumis');
        $this->assertSame('EN_ATTENTE', $compte->fresh()->statut);
        $this->post('/connexion', ['email' => $compte->emailconnexion, 'password' => 'Benevole!2026', 'espace' => 'benevole'])->assertSessionHasErrors('email');
        $this->actingAs($this->personnel('Engagement'))->post("/administration/benevoles/{$compte->idcompte}/validation", ['decision' => 'APPROUVEE'])->assertSessionHasNoErrors();
        $this->assertSame('ACTIF', $compte->fresh()->statut);
        $this->assertDatabaseCount('administrateur', 1);
        $this->assertDatabaseHas('journal_administration', ['action' => 'INSCRIPTION_APPROUVEE', 'idobjet' => $compte->idcompte]);
    }

    public function test_approuver_avant_confirmation_email_ne_connecte_pas_prematurement(): void
    {
        $compte = $this->compte(['statut' => 'EN_ATTENTE', 'emailvalide' => false]);
        Benevole::create(['idcompte' => $compte->idcompte]);
        app(ValidationInscriptions::class)->enregistrer($compte, 'benevole');
        $this->actingAs($this->personnel('Engagement'))->post("/administration/benevoles/{$compte->idcompte}/validation", ['decision' => 'APPROUVEE'])->assertSessionHasNoErrors();
        $this->assertSame('EN_ATTENTE', $compte->fresh()->statut);
        $compte->fresh()->markEmailAsVerified();
        $this->assertSame('ACTIF', $compte->fresh()->statut);
    }

    public function test_un_lien_email_ne_reactive_pas_un_compte_refuse_ou_suspendu(): void
    {
        foreach (['REFUSE', 'SUSPENDU'] as $statut) {
            $compte = $this->compte(['statut' => $statut, 'emailvalide' => false]);
            $compte->markEmailAsVerified();
            $this->assertSame($statut, $compte->fresh()->statut);
            $this->assertTrue($compte->fresh()->emailvalide);
        }
    }

    public function test_les_toggles_sont_separes_et_non_retroactifs(): void
    {
        $compte = $this->compte(['statut' => 'EN_ATTENTE']);
        Benevole::create(['idcompte' => $compte->idcompte]);
        app(ValidationInscriptions::class)->enregistrer($compte, 'benevole');
        $this->actingAs($this->personnel())->put('/administration/parametres', [
            'validation_benevoles' => '0', 'validation_associations' => '1', 'moderation_annonces' => '1', 'motif' => 'Essai du parcours automatique bénévole.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('EN_ATTENTE', $compte->fresh()->validation->statut);
        $this->assertTrue(ParametrePlateforme::exigeValidation('association'));
        $this->assertFalse(ParametrePlateforme::exigeValidation('benevole'));
        $nouveau = $this->compte(['statut' => 'EN_ATTENTE', 'emailvalide' => false]);
        app(ValidationInscriptions::class)->enregistrer($nouveau, 'benevole');
        $this->assertSame('NON_REQUISE', $nouveau->validation->statut);
        $nouveau->markEmailAsVerified();
        $this->assertSame('ACTIF', $nouveau->fresh()->statut);
    }

    public function test_une_association_attend_la_validation_du_service_diffusion(): void
    {
        $this->post('/inscription/association', [
            'rna' => 'W123456789', 'nom_association' => 'Association du Lac', 'codedomaine' => 'SOLIDARITE',
            'ville' => 'Annecy', 'codepostal' => '74000', 'nom' => 'Durand', 'prenom' => 'Lina', 'email' => 'asso@example.test',
            'password' => 'Association!2026', 'password_confirmation' => 'Association!2026', 'representant' => '1',
        ])->assertRedirect('/association/en-attente')->assertSessionHasNoErrors();
        $compte = Compte::where('emailconnexion', 'asso@example.test')->firstOrFail();
        $association = Association::firstOrFail();
        $this->assertSame('EN_ATTENTE', $compte->statut);
        $this->assertAuthenticatedAs($compte);
        $this->get('/association/en-attente')->assertOk()->assertSee('Votre association est en attente de vérification');
        $diffusion = $this->personnel('Diffusion');
        $url = "/administration/associations/{$association->idassociation}/validation/{$compte->idcompte}";
        $this->actingAs($diffusion)->post($url, ['decision' => 'APPROUVEE'])->assertSessionHasErrors('registre_verifie');
        $this->actingAs($diffusion)->post($url, ['decision' => 'APPROUVEE', 'registre_verifie' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('VERIFIEE', $association->fresh()->statutverification);
        $this->assertSame('ACTIF', $compte->fresh()->statut);
        $this->actingAs($diffusion)->post($url, ['decision' => 'REFUSEE', 'motif' => 'Double décision'])->assertSessionHasErrors('decision');
    }

    public function test_un_refus_exige_un_motif_et_est_journalise(): void
    {
        $compte = $this->compte(['statut' => 'EN_ATTENTE']);
        Benevole::create(['idcompte' => $compte->idcompte]);
        app(ValidationInscriptions::class)->enregistrer($compte, 'benevole');
        $this->actingAs($this->personnel('Engagement'));
        $url = "/administration/benevoles/{$compte->idcompte}/validation";
        $this->post($url, ['decision' => 'REFUSEE'])->assertSessionHasErrors('motif');
        $this->post($url, ['decision' => 'REFUSEE', 'motif' => 'Inscription non conforme.'])->assertSessionHasNoErrors();
        $this->assertSame('REFUSE', $compte->fresh()->statut);
        $this->assertDatabaseHas('journal_administration', ['action' => 'INSCRIPTION_REFUSEE', 'motif' => 'Inscription non conforme.']);
    }

    public function test_decouverte_et_basique_bloquent_la_quatrieme_soumission_sans_insertions_partielles(): void
    {
        foreach (['DECOUVERTE', 'BASIQUE'] as $code) {
            $compte = $this->compte();
            $association = $this->association($compte);
            if ($code !== 'DECOUVERTE') {
                $this->abonnement($association, $code);
            }
            for ($i = 0; $i < 3; $i++) {
                $this->mission($association);
            }
            $avant = Mission::count();
            $offres = OffreMission::count();
            $this->actingAs($compte)->post('/missions', $this->donneesMission($association))->assertSessionHasErrors('mission');
            $this->assertSame($avant, Mission::count());
            $this->assertSame($offres, OffreMission::count());
        }
    }

    public function test_confort_autorise_neuf_et_refuse_la_dixieme_annonce(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $this->abonnement($association, 'CONFORT');
        for ($i = 0; $i < 8; $i++) {
            $this->mission($association);
        }
        $this->actingAs($compte)->post('/missions', $this->donneesMission($association))->assertRedirect('/mes-missions')->assertSessionHasNoErrors();
        $this->assertSame(9, $association->missions()->count());
        $this->post('/missions', $this->donneesMission($association))->assertSessionHasErrors('mission');
    }

    public function test_les_annonces_en_attente_reservent_le_quota_mais_pas_les_brouillons_ni_archives(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        foreach (['PUBLIEE', 'EN_ATTENTE_MODERATION', 'EN_ATTENTE_JURIDIQUE', 'BROUILLON', 'ARCHIVEE'] as $statut) {
            $this->mission($association, $statut);
        }
        $this->actingAs($compte)->post('/missions', $this->donneesMission($association))->assertSessionHasErrors('mission');
        $this->post('/missions', $this->donneesMission($association, ['statut' => 'BROUILLON']))->assertSessionHasNoErrors();
        $this->assertSame(3, app(DroitsPublication::class)->situation($association)['utilisees']);
    }

    public function test_un_abonnement_expire_ou_futur_ne_donne_pas_le_quota_confort(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $this->abonnement($association, 'CONFORT', ['debut' => today()->subYears(2), 'fin' => today()->subDay()]);
        $this->abonnement($association, 'CONFORT', ['debut' => today()->addDay(), 'fin' => today()->addYear()]);
        $this->assertSame('DECOUVERTE', app(DroitsPublication::class)->situation($association)['formule']);
    }

    public function test_la_publication_immediate_est_refusee_et_les_associations_sont_isolees(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $autre = $this->association();
        $this->actingAs($compte)->post('/missions', $this->donneesMission($association, ['statut' => 'PUBLIEE']))->assertSessionHasErrors('statut');
        $this->post('/missions', $this->donneesMission($autre))->assertForbidden();
        $this->assertDatabaseCount('mission', 0);
    }

    public function test_decouverte_est_limitee_au_siege_en_presentiel_et_basique_autorise_un_autre_lieu(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $this->actingAs($compte)->post('/missions', $this->donneesMission($association, ['idlieu' => 2]))->assertSessionHasErrors('idlieu');
        $this->abonnement($association, 'BASIQUE');
        $this->post('/missions', $this->donneesMission($association, ['idlieu' => 2]))->assertSessionHasNoErrors();
    }

    public function test_une_association_non_verifiee_ne_soumet_pas_et_ses_annonces_ne_sont_plus_publiques(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte, ['statutverification' => 'SUSPENDUE']);
        $mission = $this->mission($association);
        $this->actingAs($compte)->post('/missions', $this->donneesMission($association))->assertRedirect('/association/en-attente');
        $this->get('/missions')->assertOk()->assertDontSee($mission->titre);
        $this->get('/missions/'.$mission->idmission)->assertNotFound();
    }

    public function test_archiver_libere_une_place_et_reactiver_repasse_par_la_moderation(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $mission = $this->mission($association);
        $this->actingAs($compte)->post('/missions/'.$mission->idmission.'/archiver')->assertSessionHasNoErrors();
        $this->assertSame(0, app(DroitsPublication::class)->situation($association)['utilisees']);
        $this->post('/missions/'.$mission->idmission.'/soumettre')->assertSessionHasNoErrors();
        $this->assertSame('EN_ATTENTE_MODERATION', $mission->fresh()->statut);
        $this->assertNull($mission->fresh()->publieele);
        $this->assertDatabaseCount('dossier_controle', 1);
    }

    public function test_la_modification_dune_autre_association_est_interdite(): void
    {
        $compte = $this->compte();
        $this->association($compte);
        $mission = $this->mission($this->association());
        $this->actingAs($compte)->get('/missions/'.$mission->idmission.'/edit')->assertForbidden();
        $this->put('/missions/'.$mission->idmission, ['titre' => 'Pirate', 'description' => 'test', 'statut' => 'BROUILLON'])->assertForbidden();
        $this->assertSame('Nettoyage des berges', $mission->fresh()->titre);
    }

    public function test_une_mission_sensible_exige_lavis_juridique_avant_la_diffusion(): void
    {
        $association = $this->association();
        $mission = $this->mission($association, 'EN_ATTENTE_JURIDIQUE', true);
        app(ModerationMissions::class)->ouvrir($mission);
        $diffusion = $this->personnel('Diffusion');
        $juridique = $this->personnel('Juridique');
        $this->actingAs($diffusion)->post('/administration/missions/'.$mission->idmission.'/decision', ['decision' => 'PUBLIEE'])->assertSessionHasErrors('decision');
        $this->actingAs($juridique)->post('/administration/juridique/'.$mission->idmission.'/decision', [
            'decision' => 'AVIS_FAVORABLE', 'motif' => 'Mission compatible avec le bénévolat.', 'justificatifsexiges' => 'Contrôle d’honorabilité par le service compétent.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('EN_ATTENTE_MODERATION', $mission->fresh()->statut);
        $this->actingAs($diffusion)->post('/administration/missions/'.$mission->idmission.'/decision', ['decision' => 'PUBLIEE'])->assertSessionHasNoErrors();
        $this->assertSame('PUBLIEE', $mission->fresh()->statut);
        $this->assertDatabaseCount('etape_controle', 2);
    }

    public function test_un_avis_defavorable_refuse_lannonce_et_la_diffusion_ne_peut_pas_le_contourner(): void
    {
        $mission = $this->mission($this->association(), 'EN_ATTENTE_JURIDIQUE', true);
        app(ModerationMissions::class)->ouvrir($mission);
        $this->actingAs($this->personnel('Juridique'))->post('/administration/juridique/'.$mission->idmission.'/decision', [
            'decision' => 'AVIS_DEFAVORABLE', 'motif' => 'La mission ne relève pas du bénévolat.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('REFUSEE', $mission->fresh()->statut);
        $this->actingAs($this->personnel('Diffusion'))->post('/administration/missions/'.$mission->idmission.'/decision', ['decision' => 'PUBLIEE'])->assertSessionHasErrors('decision');
    }

    public function test_le_quota_est_recontrole_lors_de_la_publication(): void
    {
        $association = $this->association();
        for ($i = 0; $i < 3; $i++) {
            $this->mission($association);
        }
        $mission = $this->mission($association, 'EN_ATTENTE_MODERATION');
        app(ModerationMissions::class)->ouvrir($mission);
        $this->actingAs($this->personnel('Diffusion'))->post('/administration/missions/'.$mission->idmission.'/decision', ['decision' => 'PUBLIEE'])->assertSessionHasErrors('mission');
        $this->assertSame('EN_ATTENTE_MODERATION', $mission->fresh()->statut);
        $this->assertDatabaseCount('etape_controle', 0);
    }

    public function test_une_seule_demande_de_modifications_est_autorisee(): void
    {
        $membre = $this->compte();
        $association = $this->association($membre);
        $mission = $this->mission($association, 'EN_ATTENTE_MODERATION');
        app(ModerationMissions::class)->ouvrir($mission);
        $diffusion = $this->personnel('Diffusion');
        $url = '/administration/missions/'.$mission->idmission.'/decision';
        $this->actingAs($diffusion)->post($url, ['decision' => 'MODIFICATIONS_DEMANDEES', 'motif' => 'Précisez la durée.'])->assertSessionHasNoErrors();
        $this->actingAs($membre)->put('/missions/'.$mission->idmission, ['titre' => $mission->titre, 'description' => 'Durée précisée : deux heures.', 'statut' => 'EN_ATTENTE_MODERATION'])->assertSessionHasNoErrors();
        $this->actingAs($diffusion)->post($url, ['decision' => 'MODIFICATIONS_DEMANDEES', 'motif' => 'Encore une précision.'])->assertSessionHasErrors('decision');
    }

    public function test_le_comptable_ne_peut_pas_abaisser_le_quota_sous_les_annonces_actives(): void
    {
        $association = $this->association();
        $this->abonnement($association, 'CONFORT');
        for ($i = 0; $i < 4; $i++) {
            $this->mission($association);
        }
        $this->actingAs($this->personnel('Comptabilite'))->post('/administration/abonnements/'.$association->idassociation, [
            'codeformule' => 'BASIQUE', 'debut' => today()->toDateString(), 'reconduction_automatic' => '0', 'reglement_verifie' => '1', 'motif' => 'Modification demandée.',
        ])->assertSessionHasErrors('codeformule');
        $this->assertSame('CONFORT', app(DroitsPublication::class)->situation($association)['formule']);
    }

    public function test_un_acces_interne_nest_jamais_cree_avec_un_mot_de_passe_en_clair_en_base(): void
    {
        $this->actingAs($this->personnel())->post('/administration/personnel', [
            'nom' => 'Durand', 'prenom' => 'Lina', 'email' => 'service@example.test', 'service' => 'Engagement',
            'password' => 'Personnel!2026', 'password_confirmation' => 'Personnel!2026',
        ])->assertSessionHasNoErrors();
        $compte = Compte::where('emailconnexion', 'service@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Personnel!2026', $compte->motdepassehache));
        $this->assertSame('Engagement', $compte->administrateur->service);
        $this->assertFalse($compte->peutAdministrer('personnel'));
    }

    public function test_un_administrateur_ne_peut_pas_se_suspendre_lui_meme(): void
    {
        $admin = $this->personnel();
        $this->actingAs($admin)->patch('/administration/personnel/'.$admin->idcompte.'/statut', ['statut' => 'SUSPENDU', 'motif' => 'test'])->assertStatus(422);
        $this->assertSame('ACTIF', $admin->fresh()->statut);
    }

    public function test_les_formulaires_mission_et_la_liste_des_brouillons_sont_accessibles_a_leur_auteur(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $mission = $this->mission($association, 'BROUILLON');
        $this->actingAs($compte)->get('/missions/create')->assertOk()->assertSee('Soumettre à la modération Benevolt')->assertDontSee('Publier immédiatement');
        $this->get('/mes-missions')->assertOk()->assertSee($mission->titre);
        $this->get('/missions/'.$mission->idmission.'/edit')->assertOk()->assertSee('Modifier votre annonce');
    }

    public function test_la_creation_dune_mission_ponctuelle_insere_les_creneaux_sans_la_publier(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $this->actingAs($compte)->post('/missions', $this->donneesMission($association, [
            'nature' => 'PONCTUELLE', 'inscriptiondirecte' => '1',
            'creneaux' => [['debut_creneau' => now()->addWeek()->toDateTimeString(), 'fin_creneau' => now()->addWeek()->addHours(2)->toDateTimeString(), 'capacite' => 5]],
        ]))->assertRedirect('/mes-missions')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('creneau', 1);
        $this->assertDatabaseHas('offre_mission', ['capacite' => 5]);
        $this->assertDatabaseHas('mission', ['statut' => 'EN_ATTENTE_MODERATION', 'publieele' => null]);
    }

    public function test_les_ecritures_des_autres_services_sont_aussi_interdites(): void
    {
        $benevole = $this->compte(['statut' => 'EN_ATTENTE']);
        Benevole::create(['idcompte' => $benevole->idcompte]);
        app(ValidationInscriptions::class)->enregistrer($benevole, 'benevole');
        $this->actingAs($this->personnel('Comptabilite'))->post('/administration/benevoles/'.$benevole->idcompte.'/validation', ['decision' => 'APPROUVEE'])->assertForbidden();
        $this->actingAs($this->personnel('Diffusion'))->put('/administration/parametres', ['validation_benevoles' => 0, 'validation_associations' => 0, 'moderation_annonces' => 1, 'motif' => 'test'])->assertForbidden();
        $this->assertSame('EN_ATTENTE', $benevole->fresh()->validation->statut);
        $this->assertTrue(ParametrePlateforme::exigeValidation('benevole'));
    }

    public function test_un_abonnement_enregistre_est_annuel_et_le_precedent_est_conserve(): void
    {
        $association = $this->association();
        $this->abonnement($association, 'BASIQUE');
        $this->actingAs($this->personnel('Comptabilite'))->post('/administration/abonnements/'.$association->idassociation, [
            'codeformule' => 'CONFORT', 'debut' => today()->toDateString(), 'reconduction_automatic' => '0', 'reglement_verifie' => '1', 'motif' => 'Règlement annuel contrôlé.',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('abonnement', ['codeformule' => 'BASIQUE', 'statut' => 'REMPLACE']);
        $this->assertDatabaseHas('abonnement', ['codeformule' => 'CONFORT', 'statut' => 'ACTIF']);
        $this->assertSame(today()->addYearNoOverflow()->subDay()->toDateString(), Abonnement::where('codeformule', 'CONFORT')->firstOrFail()->fin->toDateString());
        $this->assertSame(9, app(DroitsPublication::class)->situation($association)['limite']);
    }

    public function test_un_referent_ne_modifie_pas_lannonce_confiee_a_un_autre_referent(): void
    {
        $auteur = $this->compte();
        $association = $this->association($auteur);
        $mission = $this->mission($association);
        $autre = $this->compte();
        $autre->associations()->attach($association->idassociation, ['role' => 'REFERENT', 'actif' => true]);
        $this->actingAs($autre)->get('/missions/'.$mission->idmission.'/edit')->assertForbidden();
        $this->post('/missions/'.$mission->idmission.'/archiver')->assertForbidden();
    }

    public function test_les_vues_de_detail_et_formulaires_sont_accessibles_au_bon_service(): void
    {
        $this->withoutExceptionHandling();
        $compte = $this->compte();
        Benevole::create(['idcompte' => $compte->idcompte]);
        $association = $this->association();
        $mission = $this->mission($association, 'EN_ATTENTE_MODERATION');
        app(ModerationMissions::class)->ouvrir($mission);
        $this->actingAs($this->personnel());
        foreach (['/administration/benevoles/'.$compte->idcompte, '/administration/associations/'.$association->idassociation,
            '/administration/missions/'.$mission->idmission, '/administration/abonnements/'.$association->idassociation] as $url) {
            $this->get($url)->assertOk()->assertSee('name="_token"', false);
        }
    }

    public function test_le_profil_et_la_suspension_benevole_sont_modifiables_et_journalises(): void
    {
        $compte = $this->compte();
        Benevole::create(['idcompte' => $compte->idcompte]);
        $this->actingAs($this->personnel('Engagement'));
        $this->patch('/administration/benevoles/'.$compte->idcompte, [
            'nom' => 'Durand', 'prenom' => 'Lina', 'telephone' => '0612345678', 'motif' => 'Correction demandée par la personne.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Durand', $compte->fresh()->nom);
        $this->patch('/administration/benevoles/'.$compte->idcompte.'/statut', ['statut' => 'SUSPENDU', 'motif' => 'Compte suspendu pour examen.'])->assertSessionHasNoErrors();
        $this->assertSame('SUSPENDU', $compte->fresh()->statut);
        $this->assertDatabaseHas('journal_administration', ['action' => 'COMPTE_SUSPENDU', 'idobjet' => $compte->idcompte]);
    }

    public function test_administration_et_engagement_modifient_tous_les_statuts_benevoles(): void
    {
        foreach (['Administration', 'Engagement'] as $service) {
            $acteur = $this->personnel($service);
            $compte = $this->compte(['statut' => 'EN_ATTENTE']);
            Benevole::create(['idcompte' => $compte->idcompte]);
            app(ValidationInscriptions::class)->enregistrer($compte, 'benevole');
            $this->actingAs($acteur);
            $url = '/administration/benevoles/'.$compte->idcompte;
            $this->get($url)->assertOk()->assertSee('Modifier le statut du bénévole')->assertSee('name="statut"', false);

            foreach (['ACTIF', 'REFUSE', 'SUSPENDU', 'EN_ATTENTE', 'ACTIF'] as $statut) {
                $this->from($url)->patch($url.'/statut', ['statut' => $statut, 'motif' => 'Réexamen du compte.'])
                    ->assertRedirect($url)->assertSessionHasNoErrors();
                $this->assertSame($statut, $compte->fresh()->statut);
                $this->assertDatabaseHas('journal_administration', [
                    'action' => 'COMPTE_'.$statut, 'idobjet' => $compte->idcompte,
                    'idadministrateur' => $acteur->administrateur->idadministrateur, 'motif' => 'Réexamen du compte.',
                ]);
                $decision = match ($statut) {
                    'ACTIF' => 'APPROUVEE', 'EN_ATTENTE' => 'EN_ATTENTE', default => 'REFUSEE',
                };
                $this->assertSame($decision, $compte->fresh()->validation->statut);
                $this->assertSame($statut === 'ACTIF', $compte->fresh()->peutAcceder('benevole'));
            }
        }
    }

    public function test_les_autres_roles_ne_modifient_pas_les_statuts_benevoles(): void
    {
        $compte = $this->compte();
        Benevole::create(['idcompte' => $compte->idcompte]);
        $url = '/administration/benevoles/'.$compte->idcompte.'/statut';
        $donnees = ['statut' => 'SUSPENDU', 'motif' => 'Essai interdit.'];
        $this->patch($url, $donnees)->assertRedirect('/connexion');
        foreach (['Diffusion', 'Juridique', 'Comptabilite', 'Inconnu'] as $service) {
            $this->actingAs($this->personnel($service))->patch($url, $donnees)->assertForbidden();
        }
        $association = $this->compte();
        $this->association($association);
        foreach ([$association, $compte] as $acteur) {
            $this->actingAs($acteur)->patch($url, $donnees)->assertForbidden();
        }
        $personnelSuspendu = $this->personnel('Engagement');
        $personnelSuspendu->update(['statut' => 'SUSPENDU']);
        $this->actingAs($personnelSuspendu)->patch($url, $donnees)->assertForbidden();
        $this->assertSame('ACTIF', $compte->fresh()->statut);
        $this->assertDatabaseCount('journal_administration', 0);
    }

    public function test_activer_sans_email_exige_une_confirmation_manuelle_meme_sans_dossier(): void
    {
        $this->actingAs($this->personnel('Engagement'));
        foreach ([false, true] as $avecDossier) {
            $compte = $this->compte(['statut' => 'EN_ATTENTE', 'emailvalide' => false]);
            Benevole::create(['idcompte' => $compte->idcompte]);
            if ($avecDossier) {
                app(ValidationInscriptions::class)->enregistrer($compte, 'benevole');
            }
            $this->patch('/administration/benevoles/'.$compte->idcompte.'/statut', [
                'statut' => 'ACTIF', 'motif' => 'Approbation du compte.',
            ])->assertSessionHasErrors('activer_sans_confirmation_email');
            $this->assertSame('EN_ATTENTE', $compte->fresh()->statut);
            $this->assertFalse($compte->fresh()->emailvalide);
            if ($avecDossier) {
                $this->assertSame('EN_ATTENTE', $compte->fresh()->validation->statut);
            } else {
                $this->assertNull($compte->fresh()->validation);
            }
        }
        $this->assertDatabaseCount('journal_administration', 0);
    }

    public function test_activation_manuelle_sans_email_par_administration_et_engagement(): void
    {
        foreach (['Administration', 'Engagement'] as $service) {
            foreach ([false, true] as $avecDossier) {
                $compte = $this->compte(['statut' => 'EN_ATTENTE', 'emailvalide' => false]);
                Benevole::create(['idcompte' => $compte->idcompte]);
                if ($avecDossier) {
                    app(ValidationInscriptions::class)->enregistrer($compte, 'benevole');
                }
                $acteur = $this->personnel($service);
                $url = '/administration/benevoles/'.$compte->idcompte;
                $this->actingAs($acteur)->get($url)->assertOk()->assertSee('name="activer_sans_confirmation_email"', false);
                $this->patch($url.'/statut', [
                    'statut' => 'ACTIF', 'motif' => 'Activation autorisée pour la recette.', 'activer_sans_confirmation_email' => '1',
                ])->assertSessionHasNoErrors();
                $this->assertSame('ACTIF', $compte->fresh()->statut);
                $this->assertFalse($compte->fresh()->emailvalide);
                $this->assertSame('APPROUVEE', $compte->fresh()->validation->statut);
                $this->assertDatabaseHas('journal_administration', [
                    'idobjet' => $compte->idcompte, 'action' => 'ACTIVATION_MANUELLE_SANS_EMAIL',
                    'idadministrateur' => $acteur->administrateur->idadministrateur, 'motif' => 'Activation autorisée pour la recette.',
                ]);
                $this->post('/deconnexion');
                $this->post('/connexion', [
                    'email' => $compte->emailconnexion, 'password' => 'CompteTest!2026', 'espace' => 'benevole',
                ])->assertRedirect('/espace-benevole')->assertSessionHasNoErrors();
                $this->assertAuthenticatedAs($compte);
            }
        }
    }

    public function test_les_roles_non_habilites_ne_peuvent_pas_activer_sans_email(): void
    {
        $compte = $this->compte(['statut' => 'EN_ATTENTE', 'emailvalide' => false]);
        Benevole::create(['idcompte' => $compte->idcompte]);
        foreach (['Diffusion', 'Comptabilite', 'Juridique'] as $service) {
            $this->actingAs($this->personnel($service))->patch('/administration/benevoles/'.$compte->idcompte.'/statut', [
                'statut' => 'ACTIF', 'motif' => 'Essai interdit.', 'activer_sans_confirmation_email' => '1',
            ])->assertForbidden();
        }
        $this->assertSame('EN_ATTENTE', $compte->fresh()->statut);
        $this->assertDatabaseCount('journal_administration', 0);
    }

    public function test_la_suppression_logique_retire_le_compte_et_bloque_ses_acces(): void
    {
        foreach (['Administration', 'Engagement'] as $service) {
            $compte = $this->compte(['statut' => 'EN_ATTENTE', 'emailvalide' => false]);
            $benevole = Benevole::create(['idcompte' => $compte->idcompte, 'diponible' => true]);
            app(ValidationInscriptions::class)->enregistrer($compte, 'benevole');
            $acteur = $this->personnel($service);
            $url = '/administration/benevoles/'.$compte->idcompte;
            $this->actingAs($acteur)->delete($url, [
                'motif_suppression' => 'Compte de test obsolète.', 'confirmer_suppression' => '1',
            ])->assertRedirect('/administration/benevoles')->assertSessionHasNoErrors();
            $this->assertSame(Compte::STATUT_SUPPRIME, $compte->fresh()->statut);
            $this->assertNull($compte->fresh()->motdepassehache);
            $this->assertFalse($benevole->fresh()->diponible);
            $this->assertDatabaseHas('journal_administration', [
                'idobjet' => $compte->idcompte, 'action' => 'COMPTE_SUPPRIME',
                'idadministrateur' => $acteur->administrateur->idadministrateur, 'motif' => 'Compte de test obsolète.',
            ]);
            $this->get('/administration/benevoles')->assertViewHas('comptes', fn ($comptes) => ! $comptes->contains('idcompte', $compte->idcompte));
            $this->get('/administration')->assertViewHas('chiffres', fn ($chiffres) => collect($chiffres)->whereIn('titre', ['Bénévoles inscrits', 'Inscriptions bénévoles à valider'])->every(fn ($chiffre) => $chiffre['nombre'] === 0));
            $this->get($url)->assertNotFound();
            $this->patch($url.'/statut', ['statut' => 'ACTIF', 'motif' => 'Tentative de réactivation.', 'activer_sans_confirmation_email' => '1'])->assertNotFound();
            $this->post($url.'/validation', ['decision' => 'APPROUVEE'])->assertNotFound();
            $this->patch($url, ['nom' => 'Durand'])->assertNotFound();
            $this->delete($url, ['motif_suppression' => 'Double clic.', 'confirmer_suppression' => '1'])->assertNotFound();
            $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
                'id' => $compte->idcompte, 'hash' => sha1($compte->emailconnexion),
            ]))->assertNotFound();
            $this->assertFalse($compte->fresh()->markEmailAsVerified());
            $this->actingAs($compte->fresh())->get('/mon-compte')->assertForbidden();
            $this->post('/deconnexion');
            $this->post('/connexion', [
                'email' => $compte->emailconnexion, 'password' => 'CompteTest!2026', 'espace' => 'benevole',
            ])->assertSessionHasErrors('email');
            $this->assertGuest();
        }
    }

    public function test_la_suppression_exige_un_motif_et_une_confirmation(): void
    {
        $compte = $this->compte();
        Benevole::create(['idcompte' => $compte->idcompte]);
        $this->actingAs($this->personnel('Engagement'));
        $url = '/administration/benevoles/'.$compte->idcompte;
        $this->delete($url, ['motif_suppression' => 'Test.'])->assertSessionHasErrors('confirmer_suppression');
        $this->delete($url, ['confirmer_suppression' => '1'])->assertSessionHasErrors('motif_suppression');
        $this->delete($url, ['motif_suppression' => 'Test.', 'confirmer_suppression' => '0'])->assertSessionHasErrors('confirmer_suppression');
        $this->assertSame('ACTIF', $compte->fresh()->statut);
        $this->assertDatabaseCount('journal_administration', 0);
    }

    public function test_la_suppression_est_reservee_aux_services_habilites(): void
    {
        $compte = $this->compte();
        Benevole::create(['idcompte' => $compte->idcompte]);
        $url = '/administration/benevoles/'.$compte->idcompte;
        $donnees = ['motif_suppression' => 'Test.', 'confirmer_suppression' => '1'];
        $this->delete($url, $donnees)->assertRedirect('/connexion');
        foreach (['Diffusion', 'Juridique', 'Comptabilite', 'Inconnu'] as $service) {
            $this->actingAs($this->personnel($service))->delete($url, $donnees)->assertForbidden();
        }
        $this->actingAs($compte)->delete($url, $donnees)->assertForbidden();
        $suspendu = $this->personnel('Engagement');
        $suspendu->update(['statut' => 'SUSPENDU']);
        $this->actingAs($suspendu)->delete($url, $donnees)->assertForbidden();
        $this->assertSame('ACTIF', $compte->fresh()->statut);
        $this->assertDatabaseCount('journal_administration', 0);
    }

    public function test_la_suppression_protege_le_personnel_et_les_membres_associatifs_meme_inactifs(): void
    {
        $personnel = $this->personnel('Diffusion');
        Benevole::create(['idcompte' => $personnel->idcompte]);
        $this->actingAs($this->personnel());
        $this->delete('/administration/benevoles/'.$personnel->idcompte, [
            'motif_suppression' => 'Test.', 'confirmer_suppression' => '1',
        ])->assertForbidden();
        foreach ([true, false] as $actif) {
            $compte = $this->compte();
            Benevole::create(['idcompte' => $compte->idcompte]);
            $association = $this->association($compte);
            $compte->associations()->updateExistingPivot($association->idassociation, ['actif' => $actif]);
            $this->delete('/administration/benevoles/'.$compte->idcompte, [
                'motif_suppression' => 'Test.', 'confirmer_suppression' => '1',
            ])->assertSessionHasErrors('confirmer_suppression');
            $this->assertSame('ACTIF', $compte->fresh()->statut);
            $this->assertNotNull($compte->fresh()->motdepassehache);
        }
        $this->assertSame('ACTIF', $personnel->fresh()->statut);
        $this->assertDatabaseCount('journal_administration', 0);
    }

    public function test_la_suppression_conserve_les_engagements_et_ne_touche_pas_aux_autres_comptes(): void
    {
        $compte = $this->compte();
        $benevole = Benevole::create(['idcompte' => $compte->idcompte]);
        $autre = $this->compte();
        $mission = $this->mission($this->association());
        $offre = $mission->offres()->firstOrFail();
        $engagement = \App\Models\Engagement::create([
            'idbenevole' => $benevole->idbenevole, 'idoffremission' => $offre->idoffremission, 'date_creation' => now(),
        ]);
        $this->actingAs($this->personnel('Engagement'))->delete('/administration/benevoles/'.$compte->idcompte, [
            'motif_suppression' => 'Fin du compte.', 'confirmer_suppression' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('engagement', ['idengagement' => $engagement->idengagement, 'idbenevole' => $benevole->idbenevole]);
        $this->assertSame('ACTIF', $autre->fresh()->statut);
        $this->assertNotNull($autre->fresh()->motdepassehache);
        $this->assertDatabaseHas('mission', ['idmission' => $mission->idmission]);
    }

    public function test_remettre_en_attente_impose_une_nouvelle_approbation(): void
    {
        $this->actingAs($this->personnel('Engagement'));
        foreach ([false, true] as $avecDossier) {
            $compte = $this->compte();
            Benevole::create(['idcompte' => $compte->idcompte]);
            if ($avecDossier) {
                app(ValidationInscriptions::class)->enregistrer($compte, 'benevole');
                app(ValidationInscriptions::class)->decider(auth()->user(), $compte, 'APPROUVEE', 'Premier contrôle.');
            }
            $this->patch('/administration/benevoles/'.$compte->idcompte.'/statut', [
                'statut' => 'EN_ATTENTE', 'motif' => 'Nouvel examen nécessaire.',
            ])->assertSessionHasNoErrors();
            $validation = $compte->fresh()->validation;
            $this->assertSame('EN_ATTENTE', $validation->statut);
            $this->assertNull($validation->traiteele);
            $this->assertNull($validation->idadministrateur);
            $compte->fresh()->markEmailAsVerified();
            $this->assertSame('EN_ATTENTE', $compte->fresh()->statut);
            $this->post('/administration/benevoles/'.$compte->idcompte.'/validation', [
                'decision' => 'APPROUVEE', 'motif' => 'Réexamen terminé.',
            ])->assertSessionHasNoErrors();
            $this->assertSame('ACTIF', $compte->fresh()->statut);
        }
    }

    public function test_modifier_le_statut_exige_un_motif_et_un_statut_connu(): void
    {
        $compte = $this->compte();
        Benevole::create(['idcompte' => $compte->idcompte]);
        $this->actingAs($this->personnel());
        $url = '/administration/benevoles/'.$compte->idcompte.'/statut';
        $this->patch($url, ['statut' => 'SUSPENDU'])->assertSessionHasErrors('motif');
        $this->patch($url, ['statut' => 'ADMINISTRATEUR', 'motif' => 'Essai.'])->assertSessionHasErrors('statut');
        $this->assertSame('ACTIF', $compte->fresh()->statut);
        $this->assertDatabaseCount('journal_administration', 0);
    }

    public function test_la_gestion_benevole_ne_modifie_pas_le_personnel_ni_la_validation_associative(): void
    {
        $personnel = $this->personnel('Diffusion');
        Benevole::create(['idcompte' => $personnel->idcompte]);
        $representant = $this->compte();
        Benevole::create(['idcompte' => $representant->idcompte]);
        $association = $this->association($representant);
        app(ValidationInscriptions::class)->enregistrer($representant, 'association', $association);
        $this->actingAs($this->personnel());
        foreach ([$personnel, $representant] as $compte) {
            $avant = $compte->fresh()->statut;
            $this->patch('/administration/benevoles/'.$compte->idcompte.'/statut', [
                'statut' => 'REFUSE', 'motif' => 'Essai hors périmètre.',
            ])->assertForbidden();
            $this->assertSame($avant, $compte->fresh()->statut);
        }
        $this->assertSame('EN_ATTENTE', $representant->fresh()->validation->statut);
        $this->assertDatabaseCount('journal_administration', 0);
    }

    public function test_renvoyer_le_meme_statut_ne_duplique_pas_le_suivi(): void
    {
        $compte = $this->compte();
        Benevole::create(['idcompte' => $compte->idcompte]);
        $this->actingAs($this->personnel('Engagement'));
        $url = '/administration/benevoles/'.$compte->idcompte.'/statut';
        $donnees = ['statut' => 'REFUSE', 'motif' => 'Compte examiné.'];
        $this->patch($url, $donnees)->assertSessionHasNoErrors();
        $this->patch($url, $donnees)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('journal_administration', 1);
        $this->assertDatabaseCount('validation_compte', 1);
        Notification::assertSentToTimes($compte, \App\Notifications\DecisionAdministrative::class, 1);
    }

    public function test_la_correction_et_la_verification_dune_structure_existante_sont_journalisees(): void
    {
        $association = $this->association(null, ['statutverification' => 'EN_ATTENTE']);
        $this->actingAs($this->personnel('Diffusion'));
        $this->patch('/administration/associations/'.$association->idassociation, [
            'nom' => 'Les Amis du Lac', 'codedomaine' => 'SOLIDARITE', 'siteweb' => 'https://association.example',
            'motif' => 'Profil corrigé avec le représentant.',
        ])->assertSessionHasNoErrors();
        $this->patch('/administration/associations/'.$association->idassociation.'/verification', [
            'statutverification' => 'VERIFIEE', 'registre_verifie' => '1', 'motif' => 'Identité vérifiée dans le registre.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('VERIFIEE', $association->fresh()->statutverification);
        $this->assertDatabaseHas('journal_administration', ['action' => 'ASSOCIATION_VERIFIEE', 'idobjet' => $association->idassociation]);
    }

    public function test_la_commande_permet_de_creer_le_premier_administrateur_sans_compte_public(): void
    {
        $this->artisan('personnel:creer', [
            'email' => 'responsable@example.test', '--service' => 'Administration', '--nom' => 'Durand', '--prenom' => 'Lina',
        ])->expectsQuestion('Mot de passe (12 caractères minimum, majuscule, minuscule, chiffre, symbole)', 'Personnel!2026')
            ->expectsQuestion('Confirmez le mot de passe', 'Personnel!2026')->assertSuccessful();
        $compte = Compte::where('emailconnexion', 'responsable@example.test')->firstOrFail();
        $this->assertTrue($compte->peutAdministrer('personnel'));
        $this->assertTrue(Hash::check('Personnel!2026', $compte->motdepassehache));
        $this->assertDatabaseCount('benevole', 0);
        $this->assertDatabaseCount('adhesion_membre', 0);
    }
}
