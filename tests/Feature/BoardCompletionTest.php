<?php

namespace Tests\Feature;

use App\Models\Administrateur;
use App\Models\Association;
use App\Models\Benevole;
use App\Models\Candidature;
use App\Models\Compte;
use App\Models\Creneau;
use App\Models\Engagement;
use App\Models\Mission;
use App\Models\OffreMission;
use App\Notifications\AlerteEngagement;
use App\Notifications\EngagementRetire;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class BoardCompletionTest extends TestCase
{
    private int $numero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        SchemaAdministration::creer();
        Notification::fake();

        Schema::table('candidature', function (Blueprint $t) {
            $t->string('etat_instruction')->nullable();
            $t->timestamp('date_transmise')->nullable();
            $t->timestamp('date_premier_echange')->nullable();
            $t->text('message_initial')->nullable();
            $t->text('motif_archivage')->nullable();
        });
        Schema::table('inscription', function (Blueprint $t) {
            $t->timestamp('date_confirmation')->nullable();
            $t->timestamp('date_annulation')->nullable();
        });
        Schema::create('conversation', function (Blueprint $t) {
            $t->increments('idconversation');
            $t->integer('idadhesionmembre')->nullable();
            $t->integer('adh_idadhesionmembre')->nullable();
            $t->integer('idbenevole');
            $t->integer('idassociation');
            $t->unsignedInteger('idengagement')->nullable();
            $t->timestamp('date_ouverture')->nullable();
            $t->timestamp('date_fermeture')->nullable();
            $t->text('motif_fermeture')->nullable();
            $t->text('motifarchivage')->nullable();
            $t->boolean('archivee')->nullable();
        });
        Schema::create('message', function (Blueprint $t) {
            $t->increments('idmessage');
            $t->integer('idcompte')->nullable();
            $t->integer('idconversation');
            $t->text('contenue');
            $t->timestamp('date_envoye');
        });
        Schema::create('favoriser_mission', function (Blueprint $t) {
            $t->unsignedInteger('idmission');
            $t->unsignedInteger('idbenevole');
            $t->primary(['idmission', 'idbenevole']);
        });
    }

    private function compte(bool $benevole = false, array $data = []): Compte
    {
        $this->numero++;
        $compte = Compte::create(array_merge([
            'nom' => 'Martin', 'prenom' => 'Camille'.$this->numero, 'emailconnexion' => "board{$this->numero}@example.test",
            'creele' => now(), 'statut' => 'ACTIF', 'emailvalide' => true, 'motdepassehache' => 'BoardTest!2026',
        ], $data));
        if ($benevole) {
            Benevole::create(['idcompte' => $compte->idcompte, 'idlieu' => 1, 'diponible' => true]);
        }

        return $compte;
    }

    private function personnel(string $service): Compte
    {
        $compte = $this->compte();
        $admin = new Administrateur;
        $admin->forceFill(['idcompte' => $compte->idcompte, 'service' => $service])->save();

        return $compte;
    }

    private function association(?Compte $membre = null, array $data = []): Association
    {
        $association = Association::create(array_merge([
            'nom' => 'Lac Propre Annecy '.$this->numero, 'numerornaousiren' => 'W12345678'.$this->numero, 'codedomaine' => 'SOLIDARITE',
            'idlieu' => 1, 'statutverification' => 'VERIFIEE',
        ], $data));
        if ($membre) {
            $membre->associations()->attach($association->idassociation, ['role' => 'PROPRIETAIRE', 'actif' => true]);
        }

        return $association;
    }

    private function mission(Association $association, array $data = []): Mission
    {
        $mission = Mission::create(array_merge([
            'idassociation' => $association->idassociation, 'idadhesionmembre' => 1, 'titre' => 'Mission '.$this->numero,
            'description' => 'Description.', 'nature' => 'REGULIERE', 'modalitepresence' => 'PRESENTIEL',
            'sensible' => false, 'statut' => 'PUBLIEE', 'inscriptiondirecte' => false,
            'creele' => now(), 'publieele' => now(), 'derniereconfirmation' => now(),
        ], $data));
        OffreMission::create(['idmission' => $mission->idmission, 'idlieu' => 1]);

        return $mission;
    }

    private function offrePonctuelle(Mission $mission, Carbon $debut, int $capacite = 5): OffreMission
    {
        $mission->update(['nature' => 'PONCTUELLE', 'inscriptiondirecte' => true]);
        $creneau = Creneau::create(['idmission' => $mission->idmission, 'debut_creneau' => $debut, 'fin_creneau' => $debut->copy()->addHours(3)]);

        return OffreMission::create(['idmission' => $mission->idmission, 'idlieu' => 1, 'idcreneau' => $creneau->idcreneau, 'capacite' => $capacite]);
    }

    /** Candidature transmise avec conversation, comme après une candidature par message. */
    private function candidature(Association $association, Mission $mission, array $attributs = []): array
    {
        $benevole = $this->compte(true);
        $offre = $mission->offres()->first();
        $conversation = DB::table('conversation')->insertGetId([
            'adh_idadhesionmembre' => 1, 'idbenevole' => $benevole->benevole->idbenevole, 'idassociation' => $association->idassociation,
            'date_ouverture' => now(), 'archivee' => false,
        ]);
        $engagement = DB::table('engagement')->insertGetId([
            'idbenevole' => $benevole->benevole->idbenevole, 'idoffremission' => $offre->idoffremission, 'date_creation' => now(),
        ]);
        DB::table('conversation')->where('idconversation', $conversation)->update(['idengagement' => $engagement]);
        DB::table('candidature')->insert(array_merge([
            'idengagement' => $engagement, 'idconversation' => $conversation, 'statut' => 'ACCEPTEE',
            'etat_instruction' => 'TRAITEE', 'date_transmise' => now(), 'date_premier_echange' => now()->subDays(2), 'message_initial' => 'Je me porte volontaire.',
        ], $attributs));

        return [$benevole, $engagement, $conversation];
    }

    public function test_benevole_peut_archiver_sa_conversation_et_lassociation_est_informee(): void
    {
        $membre = $this->compte();
        $association = $this->association($membre);
        $mission = $this->mission($association);
        [$benevole, $engagement, $conversation] = $this->candidature($association, $mission);

        $this->actingAs($benevole)->get(route('benevole.engagements.conversation', $engagement))->assertOk()->assertSee('Archiver la conversation');

        $this->actingAs($benevole)->post(route('benevole.engagements.conversation.archiver', $engagement))->assertSessionHasNoErrors();

        $this->assertTrue((bool) DB::table('conversation')->where('idconversation', $conversation)->value('archivee'));
        Notification::assertSentTo($membre, EngagementRetire::class);
        // La candidature n'est pas archivée : seul l'archivage de la conversation est demandé (sujet p. 10).
        $this->assertSame('ACCEPTEE', DB::table('candidature')->where('idengagement', $engagement)->value('statut'));
    }

    public function test_association_archive_avec_motif_et_le_benevole_est_informe(): void
    {
        $membre = $this->compte();
        $association = $this->association($membre);
        $mission = $this->mission($association);
        [$benevole, $engagement, $conversation] = $this->candidature($association, $mission);

        // Motif obligatoire.
        $this->actingAs($membre)->post(route('association.mises-en-relation.archiver', [$association->idassociation, $conversation]), [])
            ->assertSessionHasErrors('motif');

        $this->actingAs($membre)->post(route('association.mises-en-relation.archiver', [$association->idassociation, $conversation]), [
            'motif' => 'Mission déjà pourvue.',
        ])->assertSessionHasNoErrors();

        $this->assertTrue((bool) DB::table('conversation')->where('idconversation', $conversation)->value('archivee'));
        $this->assertSame('Mission déjà pourvue.', DB::table('conversation')->where('idconversation', $conversation)->value('motifarchivage'));
        $this->assertSame('ARCHIVEE', DB::table('candidature')->where('idengagement', $engagement)->value('statut'));
        Notification::assertSentTo($benevole, AlerteEngagement::class);
    }

    public function test_onglet_creneaux_affiche_places_et_inscrits(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $membre = $this->compte();
        $association = $this->association($membre);
        $mission = $this->mission($association);
        $offre = $this->offrePonctuelle($mission, now()->addDays(7), 5);

        $benevole = $this->compte(true);
        $engagement = Engagement::create(['idbenevole' => $benevole->benevole->idbenevole, 'idoffremission' => $offre->idoffremission, 'date_creation' => now()]);
        DB::table('inscription')->insert(['idengagement' => $engagement->idengagement, 'statut' => 'CONFIRMEE', 'date_confirmation' => now()]);

        $this->actingAs($membre)->get(route('missions.creneaux', $mission))
            ->assertOk()
            ->assertSee('1 inscrit(s)')
            ->assertSee('4 place(s) restante(s)')
            ->assertSee($benevole->prenom);
        Carbon::setTestNow();
    }

    public function test_mission_accomplie_par_lassociation_et_attestation_du_benevole(): void
    {
        $membre = $this->compte();
        $association = $this->association($membre);
        $mission = $this->mission($association);
        [$benevole, $engagement, $conversation] = $this->candidature($association, $mission);
        DB::table('participation')->insert(['idengagement' => $engagement, 'debuteffectif' => now()->subDays(2), 'date_validation' => now()->subDay()]);

        // Visible sur la conversation de l'association.
        $this->actingAs($membre)->get(route('association.mises-en-relation.show', [$association->idassociation, $conversation]))
            ->assertOk()->assertSee('Déclarer la mission accomplie');

        $this->actingAs($membre)->post(route('association.mises-en-relation.accomplie', [$association->idassociation, $conversation]))
            ->assertSessionHasNoErrors();

        $this->assertNotNull(DB::table('participation')->where('idengagement', $engagement)->value('date_accomplie'));
        Notification::assertSentTo($benevole, AlerteEngagement::class);

        // Attestation imprimable côté bénévole + statut « Mission accomplie ».
        $this->actingAs($benevole)->get(route('benevole.engagements.attestation', $engagement))
            ->assertOk()->assertSee('Attestation de participation')->assertSee($mission->titre)->assertSee($benevole->prenom);
        $this->actingAs($benevole)->get(route('benevole.engagements'))->assertOk()->assertSee('Mission accomplie')->assertSee('Attestation de participation');

        // Une seconde déclaration est refusée.
        $this->actingAs($membre)->post(route('association.mises-en-relation.accomplie', [$association->idassociation, $conversation]))->assertStatus(422);
    }

    public function test_favoris_ajouter_retirer_et_page_mes_favoris(): void
    {
        $benevole = $this->compte(true);
        $membre = $this->compte();
        $association = $this->association($membre);
        $mission = $this->mission($association);

        // Un visiteur non connecté n'a pas le bouton.
        $this->get(route('missions.show', $mission))->assertOk()->assertDontSee('Ajouter à mes favoris');

        // Bouton présent sur la page publique de la mission pour un bénévole connecté.
        $this->actingAs($benevole)->get(route('missions.show', $mission))->assertOk()->assertSee('Ajouter à mes favoris');

        $this->actingAs($benevole)->post(route('missions.favori', $mission))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('favoriser_mission', ['idmission' => $mission->idmission, 'idbenevole' => $benevole->benevole->idbenevole]);

        $this->actingAs($benevole)->get(route('missions.show', $mission))->assertSee('Retirer de mes favoris');
        $this->actingAs($benevole)->get(route('benevole.favoris'))->assertOk()->assertSee($mission->titre);

        $this->actingAs($benevole)->post(route('missions.favori', $mission))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('favoriser_mission', ['idmission' => $mission->idmission, 'idbenevole' => $benevole->benevole->idbenevole]);
    }

    public function test_tableau_de_bord_affiche_mises_en_relation_et_suggestions(): void
    {
        $benevole = $this->compte(true);
        $membre = $this->compte();
        $association = $this->association($membre);
        $mission = $this->mission($association, ['titre' => 'Nettoyage des berges du lac']);
        $this->candidature($association, $mission);
        $autre = $this->mission($association, ['titre' => 'Animation zéro déchet']);

        $this->actingAs($benevole)->get(route('benevole.dashboard'))
            ->assertOk()
            ->assertSee('Mes dernières mises en relation')
            ->assertSee('Nettoyage des berges du lac')
            ->assertSee('Missions suggérées')
            ->assertSee('Animation zéro déchet')
            ->assertSee('Mes favoris');
    }

    public function test_relance_juridique_apres_5_jours_sans_avis(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $juridique = $this->personnel('Juridique');
        $membre = $this->compte();
        $association = $this->association($membre);
        $mission = $this->mission($association, ['sensible' => true, 'statut' => 'EN_ATTENTE_JURIDIQUE']);
        DB::table('dossier_controle')->insert([
            'idmission' => $mission->idmission, 'type' => 'MODERATION_ANNONCE', 'statut' => 'EN_COURS',
            'ouvertle' => now()->subDays(6), 'datelimitetraitement' => null, 'datederniererelance' => null,
        ]);

        $this->artisan('benevolt:echeances')->assertSuccessful();

        $this->assertNotNull(DB::table('dossier_controle')->where('idmission', $mission->idmission)->value('datederniererelance'));
        Notification::assertSentTo($juridique, AlerteEngagement::class);
        Carbon::setTestNow();
    }

    public function test_annonce_non_corrigee_sous_7_jours_repasse_en_brouillon(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $membre = $this->compte();
        $association = $this->association($membre);
        $mission = $this->mission($association, ['statut' => 'MODIFICATIONS_DEMANDEES']);
        DB::table('dossier_controle')->insert([
            'idmission' => $mission->idmission, 'type' => 'MODERATION_ANNONCE', 'statut' => 'MODIFICATIONS_DEMANDEES',
            'ouvertle' => now()->subDays(8), 'datelimitetraitement' => now()->subDay(), 'datederniererelance' => null,
        ]);

        $this->artisan('benevolt:echeances')->assertSuccessful();

        $this->assertSame('BROUILLON', $mission->fresh()->statut);
        $this->assertDatabaseHas('rappel_annonce', ['idmission' => $mission->idmission, 'type' => 'RETOUR_BROUILLON']);
        Notification::assertSentTo($membre, AlerteEngagement::class);
        Carbon::setTestNow();
    }

    public function test_confirmation_trimestrielle_puis_archivage_sans_reponse(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $membre = $this->compte();
        $association = $this->association($membre);
        $mission = $this->mission($association, ['nature' => 'REGULIERE', 'derniereconfirmation' => now()->subMonths(4)]);

        // Premier passage : la question est posée (rappel + notification).
        $this->artisan('benevolt:echeances')->assertSuccessful();
        $this->assertDatabaseHas('rappel_annonce', ['idmission' => $mission->idmission, 'type' => 'CONFIRMATION_TRIMESTRIELLE']);
        Notification::assertSentTo($membre, AlerteEngagement::class);
        $this->assertSame('PUBLIEE', $mission->fresh()->statut);

        // Le référent confirme : retour à zéro du délai, aucun nouveau rappel.
        $this->actingAs($membre)->post(route('missions.confirmer', $mission))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('rappel_annonce', ['idmission' => $mission->idmission, 'type' => 'CONFIRMATION_TRIMESTRIELLE']);
        $this->assertTrue($mission->fresh()->derniereconfirmation->greaterThan(now()->subMonth()));
        $this->artisan('benevolt:echeances')->assertSuccessful();
        $this->assertDatabaseMissing('rappel_annonce', ['idmission' => $mission->idmission, 'type' => 'CONFIRMATION_TRIMESTRIELLE']);

        // Nouveau cycle 3 mois plus tard : la question est reposée.
        Carbon::setTestNow(now()->addMonths(4));
        $this->artisan('benevolt:echeances')->assertSuccessful();
        $this->assertDatabaseHas('rappel_annonce', ['idmission' => $mission->idmission, 'type' => 'CONFIRMATION_TRIMESTRIELLE']);
        $this->assertSame('PUBLIEE', $mission->fresh()->statut);

        // Sans confirmation sous 15 jours : archivage automatique.
        Carbon::setTestNow(now()->addDays(16));
        $this->artisan('benevolt:echeances')->assertSuccessful();
        $this->assertSame('ARCHIVEE', $mission->fresh()->statut);
        $this->assertDatabaseMissing('rappel_annonce', ['idmission' => $mission->idmission, 'type' => 'CONFIRMATION_TRIMESTRIELLE']);
        Carbon::setTestNow();
    }
}
