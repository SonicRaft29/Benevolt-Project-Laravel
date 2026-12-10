<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\Benevole;
use App\Models\Compte;
use App\Models\Creneau;
use App\Models\Engagement;
use App\Models\Inscription;
use App\Models\Mission;
use App\Models\OffreMission;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class ChoixLieuMissionTest extends TestCase
{
    private int $numero = 0;

    private Association $association;

    private Compte $membre;

    protected function setUp(): void
    {
        parent::setUp();
        SchemaAdministration::creer();
        Schema::table('inscription', function (Blueprint $t) {
            $t->timestamp('date_confirmation')->nullable();
            $t->timestamp('date_annulation')->nullable();
        });
        Schema::table('candidature', function (Blueprint $t) {
            $t->string('etat_instruction')->nullable();
            $t->timestamp('date_transmise')->nullable();
            $t->text('message_initial')->nullable();
        });
        Schema::create('conversation', function (Blueprint $t) {
            $t->increments('idconversation');
            $t->integer('adh_idadhesionmembre');
            $t->integer('idbenevole');
            $t->integer('idassociation');
            $t->unsignedInteger('idengagement')->nullable();
            $t->timestamp('date_ouverture');
            $t->boolean('archivee');
        });
        Schema::create('message', function (Blueprint $t) {
            $t->increments('idmessage');
            $t->integer('idcompte');
            $t->integer('idconversation');
            $t->text('contenue');
            $t->timestamp('date_envoye');
        });
        DB::table('lieu')->insert(['idlieu' => 3, 'ville' => 'Annecy', 'codepostal' => '74000', 'rue' => '24 avenue des Fleurs']);
        $this->membre = $this->compte();
        $this->association = Association::create(['nom' => 'Les Amis du Lac', 'numerornaousiren' => 'W740000123',
            'codedomaine' => 'SOLIDARITE', 'idlieu' => 1, 'statutverification' => 'VERIFIEE']);
        $this->membre->associations()->attach($this->association->idassociation, ['role' => 'ADMINISTRATEUR', 'actif' => true]);
    }

    private function compte(): Compte
    {
        return Compte::create(['nom' => 'Martin', 'prenom' => 'Camille', 'emailconnexion' => 'lieu'.++$this->numero.'@example.test',
            'creele' => now(), 'statut' => 'ACTIF', 'emailvalide' => true]);
    }

    private function benevole(): Compte
    {
        $compte = $this->compte();
        Benevole::create(['idcompte' => $compte->idcompte, 'diponible' => true]);

        return $compte;
    }

    private function mission(array $champs = []): Mission
    {
        return Mission::create(array_merge(['idassociation' => $this->association->idassociation,
            'idadhesionmembre' => 1, 'titre' => 'Collecte dans plusieurs lieux', 'description' => 'Collecte de matériel utile.',
            'nature' => 'PONCTUELLE', 'modalitepresence' => 'PRESENTIEL', 'inscriptiondirecte' => true,
            'statut' => 'PUBLIEE', 'creele' => now(), 'publieele' => now()], $champs));
    }

    private function offre(Mission $mission, ?int $lieu, ?int $capacite = 3, ?Creneau $creneau = null): OffreMission
    {
        if ($mission->nature === 'PONCTUELLE' && ! $creneau) {
            $creneau = Creneau::create(['idmission' => $mission->idmission,
                'debut_creneau' => now()->addDays(8)->setTime(9, 0), 'fin_creneau' => now()->addDays(8)->setTime(12, 0)]);
        }

        return OffreMission::create(['idmission' => $mission->idmission, 'idlieu' => $lieu,
            'idcreneau' => $creneau?->idcreneau, 'capacite' => $capacite]);
    }

    private function inscription(OffreMission $offre, string $statut = 'CONFIRMEE', ?Compte $compte = null): Compte
    {
        $compte ??= $this->benevole();
        $e = Engagement::create(['idbenevole' => $compte->benevole->idbenevole, 'idoffremission' => $offre->idoffremission, 'date_creation' => now()]);
        Inscription::create(['idengagement' => $e->idengagement, 'statut' => $statut, 'date_confirmation' => now()]);

        return $compte;
    }

    public function test_un_visiteur_choisit_entre_deux_adresses_de_la_meme_ville_sans_compte(): void
    {
        $m = $this->mission();
        $a = $this->offre($m, 1);
        $b = $this->offre($m, 3, 5, $a->creneau);
        $this->get(route('missions.show', $m))->assertOk()->assertSee('1 rue du Lac')->assertSee('24 avenue des Fleurs')
            ->assertSee('Sélectionnez un lieu')->assertDontSee('data-offre=', false);
        $this->get(route('missions.show', ['mission' => $m, 'lieu' => 3]))->assertOk()
            ->assertSee('5 places restantes')->assertSee('data-offre="'.$b->idoffremission.'"', false)
            ->assertDontSee('data-offre="'.$a->idoffremission.'"', false)->assertSee('Me connecter pour m’inscrire');
        $this->assertGuest();
    }

    public function test_un_seul_lieu_est_selectionne_automatiquement(): void
    {
        $m = $this->mission();
        $this->offre($m, 1, 1);
        $this->get(route('missions.show', $m))->assertOk()->assertSee('Lieu sélectionné : Annecy')->assertSee('1 place restante');
    }

    public function test_places_confirmees_comptees_par_offre_meme_si_le_creneau_est_partage(): void
    {
        $m = $this->mission();
        $a = $this->offre($m, 1, 3);
        $b = $this->offre($m, 3, 5, $a->creneau);
        $this->inscription($a);
        $this->inscription($a, 'ANNULEE');
        $this->inscription($b);
        $this->inscription($b);
        $this->assertSame(2, $a->fresh()->placesRestantes(), 'Le calcul reste juste sans compteur préchargé.');
        $this->get(route('missions.show', ['mission' => $m, 'lieu' => 1]))->assertSee('2 places restantes')->assertDontSee('3 places restantes');
        $this->get(route('missions.show', ['mission' => $m, 'lieu' => 3]))->assertSee('3 places restantes')->assertDontSee('2 places restantes');
    }

    public function test_une_inscription_met_a_jour_le_bon_lieu_et_y_redirige(): void
    {
        $m = $this->mission();
        $a = $this->offre($m, 1, 2);
        $b = $this->offre($m, 3, 2, $a->creneau);
        $compte = $this->benevole();
        $this->actingAs($compte)->post(route('missions.inscrire', $m), ['offre' => $b->idoffremission])
            ->assertRedirect(route('missions.show', ['mission' => $m, 'lieu' => 3]).'#engagement')->assertSessionHasNoErrors();
        $this->assertSame(2, $a->fresh()->placesRestantes());
        $this->assertSame(1, $b->fresh()->placesRestantes());
        $this->get(route('missions.show', ['mission' => $m, 'lieu' => 3]))->assertSee('1 place restante')->assertSee('Vous êtes inscrit(e)');
    }

    public function test_dernier_inscrit_garde_son_badge_sur_un_creneau_complet(): void
    {
        $m = $this->mission();
        $o = $this->offre($m, 1, 1);
        $compte = $this->inscription($o);
        $this->actingAs($compte)->get(route('missions.show', $m))->assertOk()->assertSee('Complet · 0 place restante')
            ->assertSee('Vous êtes inscrit(e)')->assertDontSee('M’inscrire');
    }

    public function test_lieu_etranger_prive_et_parametres_invalides_ne_selectionnent_pas_une_autre_offre(): void
    {
        $m = $this->mission();
        $this->offre($m, 1);
        $this->get(route('missions.show', ['mission' => $m, 'lieu' => 2]))->assertNotFound();
        $this->get(route('missions.show', ['mission' => $m, 'lieu' => 'abc']))->assertSessionHasErrors('lieu');
        DB::table('lieu')->where('idlieu', 3)->update(['adresse_benevole_privee' => true]);
        $this->offre($m, 3);
        $this->get(route('missions.show', $m))->assertOk()->assertDontSee('24 avenue des Fleurs');
        $this->get(route('missions.show', ['mission' => $m, 'lieu' => 3]))->assertNotFound();
    }

    public function test_capacite_inconnue_nest_pas_presentee_comme_illimitee(): void
    {
        $m = $this->mission();
        $o = $this->offre($m, 1, null);
        $this->get(route('missions.show', $m))->assertOk()->assertSee('Nombre de places non précisé')->assertDontSee('illimitées')->assertDontSee('Me connecter pour m’inscrire');
        $this->actingAs($this->benevole())->post(route('missions.inscrire', $m), ['offre' => $o->idoffremission])->assertSessionHasErrors('engagement');
        $this->assertSame(0, Engagement::count());
    }

    public function test_creneau_termine_et_mission_reguliere_ninventent_pas_de_places(): void
    {
        $m = $this->mission();
        $o = $this->offre($m, 1);
        $o->creneau->update(['debut_creneau' => now()->subDays(2), 'fin_creneau' => now()->subDay()]);
        $this->get(route('missions.show', $m))->assertOk()->assertSee('Créneau terminé')->assertDontSee('Me connecter pour m’inscrire');
        $r = $this->mission(['nature' => 'REGULIERE', 'inscriptiondirecte' => false, 'frequence' => 'Tous les samedis']);
        $this->offre($r, 1, null);
        $this->get(route('missions.show', $r))->assertOk()->assertSee('Pas de créneau précis')->assertSee('Tous les samedis')->assertDontSee('Places illimitées');
    }

    public function test_offre_sans_creneau_valide_ou_liee_a_un_autre_calendrier_nest_pas_affichee(): void
    {
        $m = $this->mission();
        OffreMission::create(['idmission' => $m->idmission, 'idlieu' => 1, 'capacite' => 10]);
        $autre = $this->mission();
        $o = $this->offre($autre, 1);
        $this->offre($m, 3, 10, $o->creneau);
        $this->get(route('missions.show', $m))->assertOk()->assertSee('Sélectionnez un lieu')->assertDontSee('data-offre=', false);
        $this->get(route('missions.show', ['mission' => $m, 'lieu' => 1]))->assertOk()->assertSee('Aucun créneau n’est encore proposé')->assertDontSee('data-offre=', false);
        $this->actingAs($this->benevole())->post(route('missions.inscrire', $m), ['offre' => OffreMission::where('idmission', $m->idmission)->first()->idoffremission])
            ->assertSessionHasErrors('engagement');
    }

    public function test_creneau_sur_deux_jours_affiche_les_deux_dates(): void
    {
        $m = $this->mission();
        $o = $this->offre($m, 1);
        $debut = now()->addDays(6)->setTime(22, 0);
        $fin = $debut->copy()->addDay()->setTime(2, 0);
        $o->creneau->update(['debut_creneau' => $debut, 'fin_creneau' => $fin]);
        $this->get(route('missions.show', $m))->assertOk()->assertSee($debut->format('d/m/Y'))->assertSee($fin->format('d/m/Y'))
            ->assertSee('22h00')->assertSee('02h00');
    }

    public function test_les_missions_non_publiees_ou_associations_non_verifiees_restent_inaccessibles(): void
    {
        $m = $this->mission(['statut' => 'BROUILLON']);
        $this->offre($m, 1);
        $this->get(route('missions.show', $m))->assertNotFound();
        $m->update(['statut' => 'PUBLIEE']);
        $this->association->update(['statutverification' => 'EN_ATTENTE']);
        $this->get(route('missions.show', $m))->assertNotFound();
    }

    public function test_inscription_refuse_un_creneau_dun_autre_lieu_sans_ecriture(): void
    {
        $m = $this->mission();
        $this->offre($m, 1);
        $o = $this->offre($m, 3);
        $this->actingAs($this->benevole())->post(route('missions.inscrire', $m), ['lieu' => 1, 'offre' => $o->idoffremission])
            ->assertSessionHasErrors('engagement');
        $this->assertSame(0, Engagement::count());
    }

    public function test_candidature_est_rattachee_au_lieu_et_creneau_selectionnes(): void
    {
        $m = $this->mission(['inscriptiondirecte' => false]);
        $a = $this->offre($m, 1);
        $b = $this->offre($m, 3, 3, $a->creneau);
        $this->actingAs($this->benevole())->post(route('missions.candidater', $m), ['lieu' => 3, 'offre' => $b->idoffremission, 'message' => 'Je propose mon aide.'])
            ->assertSessionHasNoErrors()->assertRedirect(route('missions.show', ['mission' => $m, 'lieu' => 3]).'#engagement');
        $this->assertSame($b->idoffremission, Engagement::first()->idoffremission);
        $this->assertSame(0, Inscription::count(), 'Une candidature ne réserve pas de place automatiquement.');
    }

    public function test_choix_manquant_ou_incoherent_refuse_une_candidature_ambigue(): void
    {
        $m = $this->mission(['inscriptiondirecte' => false]);
        $a = $this->offre($m, 1);
        $b = $this->offre($m, 3, 3, $a->creneau);
        $this->actingAs($this->benevole())->post(route('missions.candidater', $m), ['message' => 'Bonjour'])->assertSessionHasErrors('engagement');
        $this->post(route('missions.candidater', $m), ['lieu' => 1, 'offre' => $b->idoffremission, 'message' => 'Bonjour'])->assertSessionHasErrors('engagement');
        $this->assertSame(0, Engagement::count());
        $this->assertSame(0, DB::table('conversation')->count());
    }

    public function test_une_candidature_sur_un_lieu_ne_bloque_pas_une_autre_offre(): void
    {
        $m = $this->mission(['nature' => 'REGULIERE', 'inscriptiondirecte' => false]);
        $a = $this->offre($m, 1, null);
        $b = $this->offre($m, 3, null);
        $compte = $this->benevole();
        foreach ([$a, $b] as $o) {
            $this->actingAs($compte)->post(route('missions.candidater', $m), ['lieu' => $o->idlieu, 'offre' => $o->idoffremission, 'message' => 'Bonjour'])->assertSessionHasNoErrors();
        }
        $this->post(route('missions.candidater', $m), ['offre' => $b->idoffremission, 'message' => 'Doublon'])->assertSessionHasErrors('engagement');
        $this->assertSame(2, Engagement::count());
    }

    private function donneesCreation(array $champs = []): array
    {
        return array_merge(['idassociation' => $this->association->idassociation, 'titre' => 'Mission multi-lieux', 'description' => 'Collecter du matériel.',
            'nature' => 'PONCTUELLE', 'modalitepresence' => 'PRESENTIEL', 'idlieu' => 1, 'lieux_supplementaires' => [3], 'inscriptiondirecte' => '1',
            'statut' => 'BROUILLON', 'creneaux' => [
                ['debut_creneau' => now()->addDays(6)->setTime(9, 0)->toDateTimeString(), 'fin_creneau' => now()->addDays(6)->setTime(12, 0)->toDateTimeString(), 'capacite' => 4],
                ['debut_creneau' => now()->addDays(7)->setTime(9, 0)->toDateTimeString(), 'fin_creneau' => now()->addDays(7)->setTime(12, 0)->toDateTimeString(), 'capacite' => 6],
            ]], $champs);
    }

    public function test_creation_produit_une_offre_par_couple_lieu_creneau_sans_doublon(): void
    {
        $this->actingAs($this->membre)->post('/missions', $this->donneesCreation(['lieux_supplementaires' => [1, 3, 3]]))->assertSessionHasNoErrors();
        $this->assertSame(1, Mission::count());
        $this->assertSame(2, Creneau::count());
        $this->assertSame(4, OffreMission::count());
        $this->assertSame([4, 4, 6, 6], OffreMission::orderBy('capacite')->pluck('capacite')->all());
    }

    public function test_decouverte_refuse_un_lieu_supplementaire_hors_siege_a_la_soumission(): void
    {
        $this->actingAs($this->membre)->post('/missions', $this->donneesCreation(['statut' => 'EN_ATTENTE_MODERATION']))->assertSessionHasErrors('idlieu');
        $this->assertSame(0, Mission::count());
        $this->assertSame(0, Creneau::count());
        $this->assertSame(0, OffreMission::count());
        $this->association->abonnements()->create(['codeformule' => 'BASIQUE', 'debut' => today(), 'fin' => today()->addYear(), 'statut' => 'ACTIF']);
        $this->post('/missions', $this->donneesCreation(['statut' => 'EN_ATTENTE_MODERATION']))->assertSessionHasNoErrors();
        $this->assertSame(4, OffreMission::count());
    }

    public function test_mission_ponctuelle_sans_inscription_directe_exige_aussi_un_calendrier(): void
    {
        $this->actingAs($this->membre)->post('/missions', $this->donneesCreation(['inscriptiondirecte' => '0', 'creneaux' => []]))->assertSessionHasErrors('creneaux');
        $this->post('/missions', $this->donneesCreation(['inscriptiondirecte' => '0']))->assertSessionHasNoErrors();
        $m = Mission::first();
        $m->update(['statut' => 'PUBLIEE', 'publieele' => now()]);
        $this->get(route('missions.show', ['mission' => $m, 'lieu' => 3]))->assertOk()->assertSee('4 places restantes')->assertSee('6 places restantes');
    }

    public function test_mission_a_distance_ne_reclame_pas_de_lieu_et_ne_duplique_pas_les_places(): void
    {
        $this->actingAs($this->membre)->post('/missions', $this->donneesCreation(['modalitepresence' => 'DISTANCE', 'idlieu' => null]))->assertSessionHasNoErrors();
        $m = Mission::first();
        $m->update(['statut' => 'PUBLIEE', 'publieele' => now()]);
        $this->assertSame(2, OffreMission::count());
        $this->assertSame(0, OffreMission::whereNotNull('idlieu')->count());
        $this->get(route('missions.show', $m))->assertOk()->assertSee('Mission à distance')->assertSee('4 places restantes')->assertDontSee('Choisir un lieu');
    }
}
