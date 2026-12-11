<?php

namespace Tests\Feature;

use App\Models\AdhesionMembre;
use App\Models\Association;
use App\Models\Benevole;
use App\Models\Candidature;
use App\Models\Compte;
use App\Models\Conversation;
use App\Models\Creneau;
use App\Models\Engagement;
use App\Models\EvenementEngagement;
use App\Models\Inscription;
use App\Models\Message;
use App\Models\Mission;
use App\Models\OffreMission;
use App\Notifications\EngagementRetire;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class RetraitEngagementTest extends TestCase
{
    private int $numero = 0;

    private Compte $benevole;

    private Compte $membre;

    private Association $association;

    protected function setUp(): void
    {
        parent::setUp();
        SchemaAdministration::creer();
        Notification::fake();
        Schema::table('inscription', function (Blueprint $t) {
            $t->timestamp('date_confirmation')->nullable();
            $t->timestamp('date_annulation')->nullable();
        });
        Schema::table('candidature', function (Blueprint $t) {
            $t->text('motif_archivage')->nullable();
            $t->text('message_initial')->nullable();
            $t->string('etat_instruction')->nullable();
            $t->timestamp('date_transmise')->nullable();
        });
        Schema::create('conversation', function (Blueprint $t) {
            $t->increments('idconversation');
            $t->integer('idbenevole');
            $t->integer('idassociation');
            $t->unsignedInteger('idengagement')->nullable();
            $t->integer('adh_idadhesionmembre');
            $t->boolean('archivee')->nullable();
            $t->timestamp('date_ouverture');
            $t->timestamp('date_fermeture')->nullable();
            $t->text('motif_fermeture')->nullable();
            $t->text('motifarchivage')->nullable();
        });
        Schema::create('message', function (Blueprint $t) {
            $t->increments('idmessage');
            $t->integer('idconversation');
            $t->integer('idcompte');
            $t->timestamp('date_envoye');
            $t->text('contenue');
        });
        $this->benevole = $this->compte(true);
        $this->membre = $this->compte();
        $this->association = Association::create(['nom' => 'Association du lac', 'numerornaousiren' => 'W740000123',
            'codedomaine' => 'SOLIDARITE', 'idlieu' => 1, 'statutverification' => 'VERIFIEE']);
        $this->membre->associations()->attach($this->association->idassociation, ['role' => 'ADMINISTRATEUR', 'actif' => true]);
    }

    private function compte(bool $benevole = false): Compte
    {
        $c = Compte::create(['nom' => 'Martin', 'prenom' => 'Camille', 'emailconnexion' => 'retrait'.++$this->numero.'@example.test',
            'creele' => now(), 'statut' => 'ACTIF', 'emailvalide' => true]);
        if ($benevole) {
            Benevole::create(['idcompte' => $c->idcompte, 'diponible' => true]);
        }

        return $c;
    }

    private function offre(bool $directe = true): OffreMission
    {
        $m = Mission::create(['idassociation' => $this->association->idassociation, 'idadhesionmembre' => 1,
            'titre' => 'Collecte de démonstration', 'description' => 'Agir près du lac.', 'nature' => $directe ? 'PONCTUELLE' : 'REGULIERE',
            'modalitepresence' => 'PRESENTIEL', 'inscriptiondirecte' => $directe, 'statut' => 'PUBLIEE', 'publieele' => now(), 'sensible' => false]);
        $creneau = $directe ? Creneau::create(['idmission' => $m->idmission,
            'debut_creneau' => now()->addDay(), 'fin_creneau' => now()->addDay()->addHours(3)]) : null;

        return OffreMission::create(['idmission' => $m->idmission, 'idlieu' => 1, 'idcreneau' => $creneau?->idcreneau, 'capacite' => $directe ? 1 : null]);
    }

    private function inscription(?OffreMission $o = null): Engagement
    {
        $o ??= $this->offre();
        $e = Engagement::create(['idbenevole' => $this->benevole->benevole->idbenevole, 'idoffremission' => $o->idoffremission, 'date_creation' => now()]);
        Inscription::create(['idengagement' => $e->idengagement, 'statut' => 'CONFIRMEE', 'date_confirmation' => now()]);

        return $e;
    }

    private function candidature(): Engagement
    {
        $o = $this->offre(false);
        $conversation = Conversation::create(['idbenevole' => $this->benevole->benevole->idbenevole, 'idassociation' => $this->association->idassociation,
            'adh_idadhesionmembre' => 1, 'date_ouverture' => now(), 'archivee' => false]);
        $e = Engagement::create(['idbenevole' => $this->benevole->benevole->idbenevole, 'idoffremission' => $o->idoffremission, 'date_creation' => now()]);
        Candidature::create(['idengagement' => $e->idengagement, 'idconversation' => $conversation->idconversation,
            'statut' => 'EN_COURS', 'etat_instruction' => 'TRAITEE', 'date_transmise' => now()]);
        Message::create(['idcompte' => $this->benevole->idcompte, 'idconversation' => $conversation->idconversation, 'contenue' => 'Message à conserver', 'date_envoye' => now()]);

        return $e;
    }

    private function annuler(Engagement $e, array $donnees = [])
    {
        return $this->actingAs($this->benevole)->post(route('benevole.engagements.desinscrire', $e), $donnees + ['confirmation' => '1']);
    }

    private function retirer(Engagement $e)
    {
        return $this->actingAs($this->benevole)->post(route('benevole.engagements.retirer', $e), ['confirmation' => '1']);
    }

    public function test_desinscription_libere_une_place_conserve_historique_et_informe_association(): void
    {
        $e = $this->inscription();
        $this->assertSame(0, $e->offre->placesRestantes());
        $this->annuler($e)->assertRedirect(route('benevole.engagements'))->assertSessionHasNoErrors();
        $this->assertSame('ANNULEE', $e->fresh()->inscription->statut);
        $this->assertNotNull($e->fresh()->inscription->date_annulation);
        $this->assertSame(1, $e->offre->fresh()->placesRestantes());
        $this->assertSame(1, Engagement::count());
        $this->assertSame(1, EvenementEngagement::count());
        Notification::assertSentToTimes($this->membre, EngagementRetire::class, 1);
        $this->actingAs($this->membre)->get(route('association.engagements', $this->association))->assertOk()->assertSee('Désinscription')->assertSee('La place est libérée');
    }

    public function test_date_limite_est_la_veille_du_creneau(): void
    {
        // Sujet p. 9 : désinscription possible « jusqu’à la veille » de la mission.
        $this->travelTo('2026-12-10 20:00:00');
        $e = $this->inscription();
        $e->offre->creneau->update(['debut_creneau' => '2026-12-11 09:00:00', 'fin_creneau' => '2026-12-11 12:00:00']);

        // La veille (10/12 à 20 h) : autorisé.
        $this->annuler($e)->assertSessionHasNoErrors();
        $this->assertSame('ANNULEE', $e->fresh()->inscription->statut);

        // Le jour du créneau, même avant son début (11/12 à 8 h) : refusé.
        $e2 = $this->inscription();
        $e2->offre->creneau->update(['debut_creneau' => '2026-12-11 09:00:00', 'fin_creneau' => '2026-12-11 12:00:00']);
        $this->travelTo('2026-12-11 08:00:00');
        $this->annuler($e2)->assertSessionHasErrors('engagement');
        $this->assertSame('CONFIRMEE', $e2->fresh()->inscription->statut);
    }

    public function test_creneau_en_cours_ou_termine_ne_peut_pas_etre_annule(): void
    {
        foreach ([-1, -5] as $heures) {
            $e = $this->inscription();
            $e->offre->creneau->update(['debut_creneau' => now()->addHours($heures), 'fin_creneau' => now()->addHours($heures + 3)]);
            $this->annuler($e)->assertSessionHasErrors('engagement');
            $this->assertSame('CONFIRMEE', $e->fresh()->inscription->statut);
        }
        Notification::assertNothingSent();
    }

    public function test_on_ne_peut_pas_sinscrire_a_un_creneau_deja_commence(): void
    {
        $o = $this->offre();
        $o->creneau->update(['debut_creneau' => now()->subMinute(), 'fin_creneau' => now()->addHour()]);
        $this->actingAs($this->benevole)->post(route('missions.inscrire', $o->mission), ['offre' => $o->idoffremission])->assertSessionHasErrors('engagement');
        $this->assertSame(0, Engagement::count());
        $this->get(route('missions.show', $o->mission))->assertOk()->assertSee('inscriptions closes')->assertDontSee('M’inscrire');
    }

    public function test_annulation_repetee_ne_cree_pas_un_second_evenement_ou_mail(): void
    {
        $e = $this->inscription();
        $this->annuler($e)->assertSessionHasNoErrors();
        $date = $e->fresh()->inscription->date_annulation;
        $this->annuler($e)->assertSessionHasNoErrors();
        $this->assertSame(1, EvenementEngagement::count());
        $this->assertEquals($date, $e->fresh()->inscription->date_annulation);
        Notification::assertSentToTimes($this->membre, EngagementRetire::class, 1);
    }

    public function test_reinscription_apres_annulation_cree_un_nouvel_engagement(): void
    {
        $e = $this->inscription();
        $this->annuler($e)->assertSessionHasNoErrors();
        $this->post(route('missions.inscrire', $e->offre->mission), ['offre' => $e->idoffremission])->assertSessionHasNoErrors();
        $this->assertSame(2, Engagement::count());
        $this->assertSame(1, Inscription::where('statut', 'ANNULEE')->count());
        $this->assertSame(1, Inscription::where('statut', 'CONFIRMEE')->count());
        $this->assertSame(0, $e->offre->fresh()->placesRestantes());
    }

    public function test_annonce_archivee_nempeche_pas_le_retrait_depuis_mes_engagements(): void
    {
        $e = $this->inscription();
        $e->offre->mission->update(['statut' => 'ARCHIVEE']);
        $this->actingAs($this->benevole)->get(route('benevole.engagements'))->assertOk()->assertSee('Me désinscrire')->assertSee('n’est plus publique');
        $this->annuler($e, ['retour' => 'mission'])->assertRedirect(route('benevole.engagements'))->assertSessionHasNoErrors();
    }

    public function test_formulaire_sur_mission_complete_et_retour_au_bon_lieu(): void
    {
        $e = $this->inscription();
        $this->actingAs($this->benevole)->get(route('missions.show', $e->offre->mission))->assertOk()->assertSee('Complet · 0 place restante')->assertSee('Me désinscrire');
        $this->annuler($e, ['retour' => 'mission'])->assertRedirect(route('missions.show', ['mission' => $e->offre->mission, 'lieu' => 1]).'#localites');
        $this->get(route('missions.show', $e->offre->mission))->assertOk()->assertSee('1 place restante')->assertDontSee('Me désinscrire');
    }

    public function test_seul_le_proprietaire_peut_retirer_un_engagement(): void
    {
        $e = $this->inscription();
        $url = route('benevole.engagements.desinscrire', $e);
        $this->post($url, ['confirmation' => '1'])->assertRedirect('/connexion');
        $this->actingAs($this->compte(true))->post($url, ['confirmation' => '1'])->assertNotFound();
        $this->actingAs($this->membre)->post($url, ['confirmation' => '1'])->assertForbidden();
        $this->assertSame('CONFIRMEE', $e->fresh()->inscription->statut);
    }

    public function test_compte_suspendu_et_absence_de_confirmation_ne_modifient_rien(): void
    {
        $e = $this->inscription();
        $this->annuler($e, ['confirmation' => '0'])->assertSessionHasErrors('confirmation');
        $this->benevole->update(['statut' => 'SUSPENDU']);
        $this->annuler($e)->assertForbidden();
        $this->assertSame(0, EvenementEngagement::count());
    }

    public function test_candidature_retiree_archive_conversation_et_conserve_messages(): void
    {
        $e = $this->candidature();
        $conversation = $e->candidature->conversation;
        $this->actingAs($this->benevole)->get(route('benevole.engagements.conversation', $e))->assertOk()->assertSee('Message à conserver')->assertSee('Retirer ma candidature');
        $this->retirer($e)->assertSessionHasNoErrors();
        $this->assertSame('ARCHIVEE', $e->fresh()->candidature->statut);
        $this->assertNotNull($e->fresh()->candidature->motif_archivage);
        $this->assertTrue($conversation->fresh()->archivee);
        $this->assertNotNull($conversation->fresh()->date_fermeture);
        $this->assertSame(1, Message::count());
        $this->get(route('benevole.engagements.conversation', $e))->assertOk()->assertSee('Conversation archivée')->assertSee('Message à conserver')->assertDontSee('Retirer ma candidature');
        Notification::assertSentToTimes($this->membre, EngagementRetire::class, 1);
    }

    public function test_retrait_repete_et_actions_du_mauvais_sous_type_sont_sans_effet(): void
    {
        $e = $this->candidature();
        $this->annuler($e)->assertNotFound();
        $this->retirer($e)->assertSessionHasNoErrors();
        $this->retirer($e)->assertSessionHasNoErrors();
        $this->assertSame(1, EvenementEngagement::count());
        $inscrit = $this->inscription();
        $this->retirer($inscrit)->assertNotFound();
    }

    public function test_une_participation_accomplie_ne_perd_pas_son_historique(): void
    {
        $e = $this->candidature();
        DB::table('participation')->insert(['idengagement' => $e->idengagement, 'date_accomplie' => now()]);
        $this->retirer($e)->assertSessionHasErrors('engagement');
        $this->assertSame('EN_COURS', $e->fresh()->candidature->statut);
        $this->actingAs($this->benevole)->get(route('benevole.engagements'))->assertOk()->assertSee('Mission accomplie')->assertDontSee('Retirer ma candidature');
    }

    public function test_conversation_dun_autre_benevole_ne_peut_pas_etre_archivee_ou_lue(): void
    {
        $e = $this->candidature();
        $autre = $this->compte(true);
        $this->actingAs($autre)->get(route('benevole.engagements.conversation', $e))->assertNotFound();
        $e->candidature->conversation->update(['idbenevole' => $autre->benevole->idbenevole]);
        $this->retirer($e)->assertStatus(409);
        $this->assertSame('EN_COURS', $e->fresh()->candidature->statut);
        $this->assertFalse($e->fresh()->candidature->conversation->archivee);
        $this->assertSame(0, EvenementEngagement::count());
    }

    public function test_sensible_non_transmise_ne_revele_pas_identite_a_association(): void
    {
        $e = $this->candidature();
        $e->offre->mission->update(['sensible' => true]);
        $e->candidature->update(['etat_instruction' => 'A_VERIFIER']);
        $this->retirer($e)->assertSessionHasNoErrors();
        $this->assertFalse(EvenementEngagement::first()->visible_association);
        Notification::assertNothingSent();
        $this->actingAs($this->membre)->get(route('association.engagements', $this->association))->assertOk()->assertSee('Aucun retrait à afficher');
    }

    public function test_suivi_associatif_est_isole_et_referent_limite_a_ses_annonces(): void
    {
        $e = $this->inscription();
        $this->annuler($e)->assertSessionHasNoErrors();
        $autre = $this->compte();
        $adhesion = AdhesionMembre::create(['idcompte' => $autre->idcompte, 'idassociation' => $this->association->idassociation, 'role' => 'REFERENT', 'actif' => true]);
        $url = route('association.engagements', $this->association);
        $this->actingAs($autre)->get($url)->assertOk()->assertSee('Aucun retrait à afficher');
        $e->offre->mission->update(['idadhesionmembre' => $adhesion->idadhesionmembre]);
        $this->get($url)->assertOk()->assertSee('Le bénévole s’est désinscrit');
        $adhesion->update(['role' => 'MEMBRE']);
        $this->get($url)->assertForbidden();
        $this->actingAs($this->benevole)->get($url)->assertForbidden();
    }

    public function test_echec_du_suivi_annule_aussi_le_changement_detat(): void
    {
        $e = $this->candidature();
        EvenementEngagement::creating(fn () => throw new RuntimeException('Suivi indisponible.'));
        $this->retirer($e)->assertStatus(500);
        $this->assertSame('EN_COURS', $e->fresh()->candidature->statut);
        $this->assertFalse($e->fresh()->candidature->conversation->archivee);
        Notification::assertNothingSent();
    }

    public function test_panne_mail_ne_retire_pas_la_desinscription_ni_le_suivi(): void
    {
        $e = $this->inscription();
        $this->mock(\Illuminate\Contracts\Notifications\Dispatcher::class, fn ($mock) => $mock->shouldReceive('send')->andThrow(new RuntimeException('SMTP indisponible.')));
        $this->annuler($e)->assertSessionHasNoErrors();
        $this->assertSame('ANNULEE', $e->fresh()->inscription->statut);
        $this->assertSame(1, EvenementEngagement::count());
        $this->assertSame(1, $e->offre->fresh()->placesRestantes());
    }

    public function test_mes_engagements_ne_montre_pas_ceux_dun_autre_compte(): void
    {
        $e = $this->inscription();
        $this->actingAs($this->compte(true))->get(route('benevole.engagements'))->assertOk()->assertDontSee($e->offre->mission->titre);
    }
}
