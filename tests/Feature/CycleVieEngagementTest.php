<?php

namespace Tests\Feature;

use App\Models\Abonnement;
use App\Models\Administrateur;
use App\Models\Association;
use App\Models\Compte;
use App\Models\Mission;
use App\Models\OffreMission;
use App\Notifications\AlerteEngagement;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class CycleVieEngagementTest extends TestCase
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
    }

    private function compte(array $data = []): Compte
    {
        $this->numero++;

        return Compte::create(array_merge([
            'nom' => 'Martin', 'prenom' => 'Camille'.$this->numero, 'emailconnexion' => "compte{$this->numero}@example.test",
            'creele' => now(), 'statut' => 'ACTIF', 'emailvalide' => true, 'motdepassehache' => 'CompteTest!2026',
        ], $data));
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
            'nom' => 'Association '.$this->numero, 'numerornaousiren' => 'W123456789', 'codedomaine' => 'SOLIDARITE',
            'idlieu' => 1, 'statutverification' => 'VERIFIEE',
        ], $data));
        if ($membre) {
            $membre->associations()->attach($association->idassociation, ['role' => 'PROPRIETAIRE', 'actif' => true]);
        }

        return $association;
    }

    private function abonnement(Association $association, string $code = 'BASIQUE'): void
    {
        Abonnement::create([
            'idassociation' => $association->idassociation, 'codeformule' => $code, 'statut' => 'ACTIF',
            'debut' => today()->subDay(), 'fin' => today()->addYear(), 'reconduction_automatic' => false,
        ]);
    }

    private function mission(Association $association, string $statut = 'PUBLIEE', bool $sensible = false, string $nature = 'REGULIERE'): Mission
    {
        $mission = Mission::create([
            'idassociation' => $association->idassociation, 'idadhesionmembre' => 1, 'titre' => 'Mission '.$this->numero,
            'description' => 'Description.', 'nature' => $nature, 'modalitepresence' => 'PRESENTIEL',
            'sensible' => $sensible, 'statut' => $statut, 'creele' => now(), 'inscriptiondirecte' => false,
            'publieele' => $statut === 'PUBLIEE' ? now() : null,
        ]);
        OffreMission::create(['idmission' => $mission->idmission, 'idlieu' => 1]);

        return $mission;
    }

    private function creneau(Mission $mission, Carbon $debut, ?int $capacite = 3): OffreMission
    {
        $idCreneau = DB::table('creneau')->insertGetId([
            'idmission' => $mission->idmission, 'debut_creneau' => $debut, 'fin_creneau' => $debut->copy()->addHours(3),
        ]);

        return OffreMission::create(['idmission' => $mission->idmission, 'idcreneau' => $idCreneau, 'idlieu' => 1, 'capacite' => $capacite]);
    }

    private function candidature(Association $association, Mission $mission, array $attributs = []): array
    {
        $benevole = $this->compte();
        DB::table('benevole')->insert(['idcompte' => $benevole->idcompte, 'idlieu' => 1, 'diponible' => true]);
        $offre = $mission->offres()->first();
        $conversation = DB::table('conversation')->insertGetId([
            'adh_idadhesionmembre' => 1, 'idbenevole' => $benevole->benevole->idbenevole, 'idassociation' => $association->idassociation,
            'date_ouverture' => now(), 'archivee' => false,
        ]);
        $engagement = DB::table('engagement')->insertGetId([
            'idbenevole' => $benevole->benevole->idbenevole, 'idoffremission' => $offre->idoffremission, 'date_creation' => now(),
        ]);
        DB::table('candidature')->insert(array_merge([
            'idengagement' => $engagement, 'idconversation' => $conversation, 'statut' => 'EN_COURS',
            'etat_instruction' => 'A_VERIFIER', 'date_transmise' => now(), 'message_initial' => 'Je me porte volontaire.',
        ], $attributs));

        return [$benevole, $engagement, $conversation];
    }

    public function test_fermeture_auto_sans_reponse_24h_en_decouverte(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre); // pas d'abonnement => formule Découverte
        $mission = $this->mission($association);
        [$benevole, $engagement, $conversation] = $this->candidature($association, $mission, ['date_transmise' => now()->subHours(25)]);

        $this->artisan('benevolt:echeances')->assertSuccessful();

        $this->assertSame('ARCHIVEE', DB::table('candidature')->where('idengagement', $engagement)->value('statut'));
        $this->assertTrue((bool) DB::table('conversation')->where('idconversation', $conversation)->value('archivee'));
        Notification::assertSentTo($benevole, AlerteEngagement::class);
        Carbon::setTestNow();
    }

    public function test_pas_de_fermeture_avant_14_jours_en_basique_et_si_reponse(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre);
        $this->abonnement($association, 'BASIQUE');
        $mission = $this->mission($association);
        [$b1, $e1, $c1] = $this->candidature($association, $mission, ['date_transmise' => now()->subDays(2)]);
        // Celle-ci a une réponse d'un membre de l'association.
        [$b2, $e2, $c2] = $this->candidature($association, $mission, ['date_transmise' => now()->subDays(20)]);
        DB::table('message')->insert(['idcompte' => $assoMembre->idcompte, 'idconversation' => $c2, 'contenue' => 'Bonjour !', 'date_envoye' => now()]);

        $this->artisan('benevolt:echeances')->assertSuccessful();

        $this->assertSame('EN_COURS', DB::table('candidature')->where('idengagement', $e1)->value('statut')); // 2 j < 14 j
        $this->assertSame('EN_COURS', DB::table('candidature')->where('idengagement', $e2)->value('statut')); // répondu
        Carbon::setTestNow();
    }

    public function test_rappels_j3_et_j1_avant_creneau(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre);
        $mission = $this->mission($association, 'PUBLIEE', false, 'PONCTUELLE');
        $mission->update(['inscriptiondirecte' => true]);
        $offre = $this->creneau($mission, now()->addDays(2)); // dans 2 jours => J-3
        $benevole = $this->compte();
        DB::table('benevole')->insert(['idcompte' => $benevole->idcompte, 'idlieu' => 1, 'diponible' => true]);
        $engagement = DB::table('engagement')->insertGetId([
            'idbenevole' => $benevole->benevole->idbenevole, 'idoffremission' => $offre->idoffremission, 'date_creation' => now(),
        ]);
        DB::table('inscription')->insert(['idengagement' => $engagement, 'statut' => 'CONFIRMEE', 'date_confirmation' => now()]);

        $this->artisan('benevolt:echeances')->assertSuccessful();

        $this->assertDatabaseHas('rappel_engagement', ['idengagement' => $engagement, 'type' => 'RAPPEL_J3']);
        $this->assertDatabaseMissing('rappel_engagement', ['idengagement' => $engagement, 'type' => 'RAPPEL_J1']);
        Notification::assertSentTo($benevole, AlerteEngagement::class);
        Carbon::setTestNow();
    }

    public function test_archivage_auto_dune_mission_ponctuelle_terminee(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre);
        $terminee = $this->mission($association, 'PUBLIEE', false, 'PONCTUELLE');
        $this->creneau($terminee, now()->subDays(2));
        $aVenir = $this->mission($association, 'PUBLIEE', false, 'PONCTUELLE');
        $this->creneau($aVenir, now()->addDays(5));

        $this->artisan('benevolt:echeances')->assertSuccessful();

        $this->assertSame('ARCHIVEE', $terminee->fresh()->statut);
        $this->assertSame('PUBLIEE', $aVenir->fresh()->statut);
        Carbon::setTestNow();
    }

    public function test_rappel_j15_et_validation_de_participation(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre);
        $this->abonnement($association, 'BASIQUE');
        $mission = $this->mission($association);
        [$benevole, $engagement, $conversation] = $this->candidature($association, $mission, [
            'statut' => 'ACCEPTEE', 'date_transmise' => now()->subDays(13), 'date_premier_echange' => now()->subDays(16),
        ]);

        $this->artisan('benevolt:echeances')->assertSuccessful();
        $this->assertDatabaseHas('rappel_engagement', ['idengagement' => $engagement, 'type' => 'RAPPEL_J15']);
        Notification::assertSentTo($assoMembre, AlerteEngagement::class);

        // Le formulaire de validation apparaît 15 jours après le premier échange.
        $this->actingAs($assoMembre)->get(route('association.mises-en-relation.show', [$association->idassociation, $conversation]))
            ->assertOk()->assertSee('a-t-il rejoint la structure');

        $this->actingAs($assoMembre)->post(route('association.mises-en-relation.participation', [$association->idassociation, $conversation]), [
            'reponse' => 'REJOINT',
        ])->assertSessionHasNoErrors();

        $this->assertSame('PARTICIPATION_VALIDEE', DB::table('candidature')->where('idengagement', $engagement)->value('statut'));
        $this->assertNotNull(DB::table('participation')->where('idengagement', $engagement)->value('date_validation'));
        Notification::assertSentTo($benevole, AlerteEngagement::class);
        Carbon::setTestNow();
    }

    public function test_participation_non_archive_la_candidature(): void
    {
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre);
        $mission = $this->mission($association);
        [, $engagement, $conversation] = $this->candidature($association, $mission, [
            'statut' => 'ACCEPTEE', 'date_premier_echange' => now()->subDays(16),
        ]);

        $this->actingAs($assoMembre)->post(route('association.mises-en-relation.participation', [$association->idassociation, $conversation]), [
            'reponse' => 'NON',
        ])->assertSessionHasNoErrors();

        $this->assertSame('ARCHIVEE', DB::table('candidature')->where('idengagement', $engagement)->value('statut'));
        $this->assertTrue((bool) DB::table('conversation')->where('idconversation', $conversation)->value('archivee'));
    }

    public function test_participation_encore_en_discussion_reprogramme(): void
    {
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre);
        $mission = $this->mission($association);
        [, $engagement, $conversation] = $this->candidature($association, $mission, [
            'statut' => 'ACCEPTEE', 'date_premier_echange' => now()->subDays(16),
        ]);

        $this->actingAs($assoMembre)->post(route('association.mises-en-relation.participation', [$association->idassociation, $conversation]), [
            'reponse' => 'DISCUSSION',
        ])->assertSessionHasNoErrors();

        $reprogramme = DB::table('rappel_engagement')->where('idengagement', $engagement)->where('type', 'RAPPEL_J15')->value('reprogrammee_le');
        $this->assertNotNull($reprogramme);
        $this->assertTrue(Carbon::parse($reprogramme)->isFuture());
        $this->actingAs($assoMembre)->get(route('association.mises-en-relation.show', [$association->idassociation, $conversation]))
            ->assertOk()->assertDontSee('a-t-il rejoint la structure');
    }

    public function test_instruction_dune_candidature_sensible(): void
    {
        Notification::fake();
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre);
        $mission = $this->mission($association, 'PUBLIEE', true);
        $benevole = $this->compte();
        DB::table('benevole')->insert(['idcompte' => $benevole->idcompte, 'idlieu' => 1, 'diponible' => true]);

        // Le bénévole candidate : PAS de transmission avant instruction.
        $this->actingAs($benevole)->post(route('missions.candidater', $mission), [
            'offre' => $mission->offres()->first()->idoffremission, 'lieu' => 1, 'message' => 'Bonjour, je veux aider.',
        ])->assertSessionHasNoErrors();
        $candidature = DB::table('candidature')->first();
        $this->assertNull($candidature->date_transmise);
        $this->assertSame('A_VERIFIER', $candidature->etat_instruction);
        Notification::assertNotSentTo($assoMembre, \App\Notifications\CandidatureRecue::class);

        // Invisible de l'association tant que non transmise.
        $this->actingAs($assoMembre)->get(route('association.mises-en-relation', $association->idassociation))
            ->assertOk()->assertDontSee($mission->titre);

        // Avis juridique défavorable d'abord : pas de transmission possible.
        $juridique = $this->personnel('Juridique');
        $this->actingAs($juridique)->post(route('admin.candidatures.instruction', $candidature->idengagement), [
            'decision' => 'AVIS_DEFAVORABLE',
        ])->assertSessionHasNoErrors();
        $engagement = $this->personnel('Engagement');
        $this->actingAs($engagement)->post(route('admin.candidatures.instruction', $candidature->idengagement), [
            'decision' => 'RETENIR_TRANSMETTRE',
        ])->assertSessionHasErrors('decision'); // avis défavorable

        // Avis favorable, puis transmission.
        $this->actingAs($juridique)->post(route('admin.candidatures.instruction', $candidature->idengagement), [
            'decision' => 'AVIS_FAVORABLE',
        ])->assertSessionHasNoErrors();
        $this->actingAs($engagement)->post(route('admin.candidatures.instruction', $candidature->idengagement), [
            'decision' => 'RETENIR_TRANSMETTRE',
        ])->assertSessionHasNoErrors();

        $candidature = DB::table('candidature')->first();
        $this->assertSame('TRAITEE', $candidature->etat_instruction);
        $this->assertNotNull($candidature->date_transmise);
        // Désormais visible et notifiée à l’association.
        $this->actingAs($assoMembre)->get(route('association.mises-en-relation', $association->idassociation))
            ->assertOk()->assertSee($mission->titre);
        Notification::assertSentTo($assoMembre, \App\Notifications\CandidatureRecue::class);
    }

    public function test_refus_dune_candidature_sensible_et_droits(): void
    {
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre);
        $mission = $this->mission($association, 'PUBLIEE', true);
        [$benevole, $engagement] = $this->candidature($association, $mission, ['date_transmise' => null]);

        // Un service non habilité ne peut pas instruire.
        $this->actingAs($this->personnel('Diffusion'))->post(route('admin.candidatures.instruction', $engagement), [
            'decision' => 'REFUSER',
        ])->assertForbidden();

        $r = $this->actingAs($this->personnel('Engagement'))->post(route('admin.candidatures.instruction', $engagement), [
            'decision' => 'REFUSER', 'motif' => 'Profil non adapté.',
        ]);
        fwrite(STDERR, 'STATUS='.$r->status().' '.$r->getContent().'
');
        $r->assertSessionHasNoErrors();

        $this->assertSame('REFUSEE', DB::table('candidature')->where('idengagement', $engagement)->value('statut'));
        Notification::assertSentTo($benevole, AlerteEngagement::class);
    }

    public function test_transmission_remet_a_null_un_premier_echange_anterieur_a_la_transmission(): void
    {
        // ck_candidature_dates (base partagée) : date_premier_echange >= date_transmise.
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre);
        $mission = $this->mission($association, 'PUBLIEE', true);
        [, $engagement] = $this->candidature($association, $mission, ['date_transmise' => null]);
        // Le bénévole écrit avant la transmission : premier échange antérieur à date_transmise.
        DB::table('candidature')->where('idengagement', $engagement)->update(['date_premier_echange' => now()->subDays(2)]);

        $this->actingAs($this->personnel('Juridique'))->post(route('admin.candidatures.instruction', $engagement), [
            'decision' => 'AVIS_FAVORABLE',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->personnel('Engagement'))->post(route('admin.candidatures.instruction', $engagement), [
            'decision' => 'RETENIR_TRANSMETTRE',
        ])->assertSessionHasNoErrors();

        $c = DB::table('candidature')->where('idengagement', $engagement)->first();
        $this->assertSame('TRAITEE', $c->etat_instruction);
        $this->assertNotNull($c->date_transmise);
        $this->assertNull($c->date_premier_echange);
    }

    public function test_us37_referent_confirme_la_participation_a_tout_moment(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre);
        $mission = $this->mission($association);
        [$benevole, $engagement, $conversation] = $this->candidature($association, $mission, [
            'statut' => 'ACCEPTEE', 'date_premier_echange' => now()->subDays(3), // bien avant J+15
        ]);

        // Le bouton de confirmation est proposé dès maintenant (US37), pas seulement à J+15.
        $this->actingAs($assoMembre)->get(route('association.mises-en-relation.show', [$association->idassociation, $conversation]))
            ->assertOk()->assertSee('Confirmer que le bénévole a rejoint');

        $this->actingAs($assoMembre)->post(route('association.mises-en-relation.participation', [$association->idassociation, $conversation]), [
            'reponse' => 'REJOINT',
        ])->assertSessionHasNoErrors();

        $this->assertSame('PARTICIPATION_VALIDEE', DB::table('candidature')->where('idengagement', $engagement)->value('statut'));
        $participation = DB::table('participation')->where('idengagement', $engagement)->first();
        $this->assertNotNull($participation?->date_validation);
        $this->assertSame('2026-12-07 12:00:00', Carbon::parse($participation->debuteffectif)->format('Y-m-d H:i:s'));
        Notification::assertSentTo($benevole, AlerteEngagement::class);

        // Plus de rappel J+15 une fois la participation validée.
        $this->artisan('benevolt:echeances')->assertSuccessful();
        $this->assertDatabaseMissing('rappel_engagement', ['idengagement' => $engagement, 'type' => 'RAPPEL_J15']);

        // Le bouton disparaît et une seconde validation est refusée.
        $this->actingAs($assoMembre)->get(route('association.mises-en-relation.show', [$association->idassociation, $conversation]))
            ->assertOk()->assertDontSee('Confirmer que le bénévole a rejoint');
        $this->actingAs($assoMembre)->post(route('association.mises-en-relation.participation', [$association->idassociation, $conversation]), [
            'reponse' => 'REJOINT',
        ])->assertStatus(404);
        Carbon::setTestNow();
    }

    public function test_non_et_discussion_refuses_par_lapi_avant_j15(): void
    {
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre);
        $mission = $this->mission($association);
        [, $engagement, $conversation] = $this->candidature($association, $mission, [
            'statut' => 'ACCEPTEE', 'date_premier_echange' => now()->subDays(3),
        ]);

        // Seule la confirmation « oui » est possible avant 15 jours (US37) ;
        // « non » et « encore en discussion » répondent à la question automatique J+15.
        $this->actingAs($assoMembre)->post(route('association.mises-en-relation.participation', [$association->idassociation, $conversation]), [
            'reponse' => 'NON',
        ])->assertStatus(422);
        $this->actingAs($assoMembre)->post(route('association.mises-en-relation.participation', [$association->idassociation, $conversation]), [
            'reponse' => 'DISCUSSION',
        ])->assertStatus(422);

        $this->assertSame('ACCEPTEE', DB::table('candidature')->where('idengagement', $engagement)->value('statut'));
        $this->assertDatabaseMissing('participation', ['idengagement' => $engagement]);
    }

    public function test_us37_un_referent_dune_autre_annonce_ne_peut_pas_valider(): void
    {
        $assoMembre = $this->compte();
        $association = $this->association($assoMembre); // propriétaire, idadhesionmembre = 1 = référent de l’annonce
        $mission = $this->mission($association);
        [, $engagement, $conversation] = $this->candidature($association, $mission, [
            'statut' => 'ACCEPTEE', 'date_premier_echange' => now()->subDays(3),
        ]);

        $autreReferent = $this->compte();
        $autreReferent->associations()->attach($association->idassociation, ['role' => 'REFERENT', 'actif' => true]);

        $this->actingAs($autreReferent)->post(route('association.mises-en-relation.participation', [$association->idassociation, $conversation]), [
            'reponse' => 'REJOINT',
        ])->assertStatus(404);

        $this->assertSame('ACCEPTEE', DB::table('candidature')->where('idengagement', $engagement)->value('statut'));
        $this->assertDatabaseMissing('participation', ['idengagement' => $engagement]);
    }
}
