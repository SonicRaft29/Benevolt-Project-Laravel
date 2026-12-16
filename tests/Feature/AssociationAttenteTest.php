<?php

namespace Tests\Feature;

use App\Models\Administrateur;
use App\Models\Association;
use App\Models\Benevole;
use App\Models\Compte;
use App\Models\Mission;
use App\Models\OffreMission;
use App\Services\ValidationInscriptions;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class AssociationAttenteTest extends TestCase
{
    private int $numero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        SchemaAdministration::creer();
        Notification::fake();
    }

    private function compte(string $statut = 'ACTIF'): Compte
    {
        $this->numero++;

        return Compte::create([
            'nom' => 'Martin', 'prenom' => 'Camille', 'emailconnexion' => "attente{$this->numero}@example.test",
            'creele' => now(), 'statut' => $statut, 'emailvalide' => false, 'motdepassehache' => 'CompteTest!2026',
        ]);
    }

    private function association(Compte $compte, string $statut = 'EN_ATTENTE', string $role = 'ADMINISTRATEUR', bool $actif = true): Association
    {
        $this->numero++;
        $association = Association::create([
            'nom' => 'Association '.$this->numero, 'numerornaousiren' => 'W'.str_pad((string) $this->numero, 9, '0', STR_PAD_LEFT),
            'codedomaine' => 'SOLIDARITE', 'idlieu' => 1, 'statutverification' => $statut,
        ]);
        $compte->associations()->attach($association->idassociation, ['role' => $role, 'actif' => $actif]);

        return $association;
    }

    private function mission(Association $association, string $statut = 'BROUILLON'): Mission
    {
        $mission = Mission::create([
            'idassociation' => $association->idassociation, 'idadhesionmembre' => $association->membres()->firstOrFail()->idadhesionmembre,
            'titre' => 'Collecte au siège', 'description' => 'Préparer une collecte.', 'nature' => 'REGULIERE',
            'modalitepresence' => 'PRESENTIEL', 'sensible' => false, 'statut' => $statut, 'creele' => now(),
        ]);
        OffreMission::create(['idmission' => $mission->idmission, 'idlieu' => 1]);

        return $mission;
    }

    private function donnees(Association $association, string $statut = 'BROUILLON'): array
    {
        return ['idassociation' => $association->idassociation, 'titre' => 'Nouvelle collecte', 'description' => 'Préparer une collecte.',
            'nature' => 'REGULIERE', 'modalitepresence' => 'PRESENTIEL', 'idlieu' => 1, 'statut' => $statut];
    }

    public function test_un_representant_en_attente_peut_se_connecter_uniquement_pour_suivre_sa_verification(): void
    {
        $compte = $this->compte('EN_ATTENTE');
        $association = $this->association($compte);
        $this->post('/connexion', ['email' => $compte->emailconnexion, 'password' => 'CompteTest!2026', 'espace' => 'association'])
            ->assertRedirect('/association/en-attente')->assertSessionHas('espace', 'association');
        $this->assertAuthenticatedAs($compte);
        $this->get('/association/en-attente')->assertOk()->assertSee($association->nom)
            ->assertSee('Votre association est en attente de vérification')->assertSee('service Diffusion')
            ->assertDontSee('href="'.route('missions.create').'"', false);
        foreach (['/espace-asso', '/tableau-de-bord', '/mes-missions', '/missions/create'] as $url) {
            $this->get($url)->assertRedirect('/association/en-attente');
        }
        foreach (['/administration', '/espace-personnel', '/espace-benevole', '/mon-compte'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->assertSame('EN_ATTENTE', $compte->fresh()->statut);
        $this->assertSame('EN_ATTENTE', $association->fresh()->statutverification);
        $this->post('/deconnexion')->assertRedirect('/connexion');
        $this->assertGuest();
    }

    public function test_aucune_mission_meme_brouillon_ne_peut_etre_creee_avant_verification(): void
    {
        foreach (['EN_ATTENTE', 'ACTIF'] as $statutCompte) {
            foreach (['EN_ATTENTE', 'REFUSEE', 'SUSPENDUE'] as $statutAssociation) {
                $compte = $this->compte($statutCompte);
                $association = $this->association($compte, $statutAssociation);
                $this->actingAs($compte);
                foreach (['BROUILLON', 'EN_ATTENTE_MODERATION', 'PUBLIEE'] as $statutMission) {
                    $this->post('/missions', $this->donnees($association, $statutMission))->assertRedirect('/association/en-attente');
                }
                $this->get('/espace-asso')->assertRedirect('/association/en-attente');
            }
        }
        $this->assertDatabaseCount('mission', 0);
        $this->assertDatabaseCount('offre_mission', 0);
        $this->assertDatabaseCount('creneau', 0);
        $this->assertDatabaseCount('dossier_controle', 0);
    }

    public function test_la_validation_diffusion_debloque_le_meme_compte_et_la_creation_de_mission(): void
    {
        $compte = $this->compte('EN_ATTENTE');
        $association = $this->association($compte);
        app(ValidationInscriptions::class)->enregistrer($compte, 'association', $association);
        $this->actingAs($compte)->get('/association/en-attente')->assertOk();
        $diffusion = $this->compte();
        $personnel = new Administrateur;
        $personnel->forceFill(['idcompte' => $diffusion->idcompte, 'service' => 'Diffusion'])->save();
        $this->actingAs($diffusion)->post('/administration/associations/'.$association->idassociation.'/validation/'.$compte->idcompte, [
            'decision' => 'APPROUVEE', 'registre_verifie' => '1', 'motif' => 'Identité vérifiée.',
        ])->assertSessionHasNoErrors();
        $this->actingAs($compte->fresh())->get('/association/en-attente')->assertRedirect('/espace-asso');
        $this->get('/espace-asso')->assertOk()->assertSee('Créer une mission');
        $this->get('/missions/create')->assertOk();
        $this->post('/missions', $this->donnees($association, 'EN_ATTENTE_MODERATION'))->assertRedirect('/mes-missions')->assertSessionHasNoErrors();
        $this->assertSame('VERIFIEE', $association->fresh()->statutverification);
        $this->assertSame('ACTIF', $compte->fresh()->statut);
        $this->assertDatabaseHas('mission', ['idassociation' => $association->idassociation, 'statut' => 'EN_ATTENTE_MODERATION']);
    }

    public function test_un_compte_multi_associations_ne_contourne_pas_la_verification_dune_structure(): void
    {
        $compte = $this->compte();
        $attente = $this->association($compte);
        $verifiee = $this->association($compte, 'VERIFIEE');
        $mission = $this->mission($attente);
        $this->actingAs($compte)->get('/espace-asso')->assertOk()->assertSee('Suivre la vérification')->assertSee('Créer une mission')
            ->assertDontSee('href="'.route('missions.create', ['association' => $attente->idassociation]).'"', false);
        $this->get('/missions/create')->assertOk()->assertViewHas('adhesions', fn ($adhesions) => $adhesions->count() === 1 && $adhesions->first()->idassociation === $verifiee->idassociation);
        $this->get('/missions/create?association='.$attente->idassociation)->assertRedirect('/association/en-attente');
        $this->get('/mes-missions?association='.$attente->idassociation)->assertRedirect('/association/en-attente');
        $this->get('/mes-missions')->assertOk()->assertViewHas('missions', fn ($missions) => $missions->isEmpty());
        foreach (['BROUILLON', 'EN_ATTENTE_MODERATION'] as $statut) {
            $this->post('/missions', $this->donnees($attente, $statut))->assertRedirect('/association/en-attente');
        }
        $this->get('/missions/'.$mission->idmission.'/edit')->assertRedirect('/association/en-attente');
        $this->put('/missions/'.$mission->idmission, $this->donnees($attente))->assertRedirect('/association/en-attente');
        $this->patch('/missions/'.$mission->idmission, $this->donnees($attente))->assertRedirect('/association/en-attente');
        $this->post('/missions/'.$mission->idmission.'/soumettre')->assertRedirect('/association/en-attente');
        $this->post('/missions/'.$mission->idmission.'/archiver')->assertRedirect('/association/en-attente');
        $this->delete('/missions/'.$mission->idmission)->assertRedirect('/association/en-attente');
        $this->assertSame('BROUILLON', $mission->fresh()->statut);
        $this->assertSame('Collecte au siège', $mission->fresh()->titre);
        $this->assertDatabaseCount('mission', 1);
        $this->assertDatabaseCount('dossier_controle', 0);
        $this->post('/missions', $this->donnees($verifiee))->assertRedirect('/mes-missions')->assertSessionHasNoErrors();
    }

    public function test_une_session_deja_ouverte_est_bloquee_des_que_lassociation_nest_plus_verifiee(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte, 'VERIFIEE');
        $mission = $this->mission($association);
        $this->actingAs($compte)->get('/espace-asso')->assertOk();
        $association->update(['statutverification' => 'SUSPENDUE']);
        $this->get('/espace-asso')->assertRedirect('/association/en-attente');
        $this->get('/association/en-attente')->assertOk()->assertSee('Votre association est suspendue');
        $this->post('/missions', $this->donnees($association))->assertRedirect('/association/en-attente');
        $this->post('/missions/'.$mission->idmission.'/soumettre')->assertRedirect('/association/en-attente');
        $this->assertDatabaseCount('mission', 1);
        $this->assertSame('BROUILLON', $mission->fresh()->statut);
    }

    public function test_la_page_attente_ne_divulgue_que_les_structures_du_compte(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $autre = $this->association($this->compte());
        $inactive = $this->association($compte, 'EN_ATTENTE', 'ADMINISTRATEUR', false);
        $this->get('/association/en-attente')->assertRedirect('/connexion');
        $this->actingAs($compte)->get('/association/en-attente?association='.$autre->idassociation)
            ->assertOk()->assertSee($association->nom)->assertDontSee($autre->nom)->assertDontSee($inactive->nom);
        $compte->associations()->detach($association->idassociation);
        $this->get('/association/en-attente')->assertForbidden();
    }

    public function test_les_comptes_suspendus_refuses_supprimes_ou_benevoles_en_attente_ne_gagnent_pas_dacces(): void
    {
        foreach (['SUSPENDU', 'REFUSE', 'SUPPRIME', 'DESACTIVE'] as $statut) {
            $compte = $this->compte($statut);
            $this->association($compte);
            $this->post('/connexion', ['email' => $compte->emailconnexion, 'password' => 'CompteTest!2026', 'espace' => 'association'])
                ->assertSessionHasErrors('email');
            $this->assertGuest();
            $this->actingAs($compte)->get('/association/en-attente')->assertForbidden();
            $this->post('/deconnexion');
        }
        $benevole = $this->compte('EN_ATTENTE');
        Benevole::create(['idcompte' => $benevole->idcompte]);
        $this->post('/connexion', ['email' => $benevole->emailconnexion, 'password' => 'CompteTest!2026', 'espace' => 'benevole'])
            ->assertRedirect('/inscription/attente');
        $this->assertGuest();
        $this->get('/espace-benevole')->assertRedirect('/connexion');
        foreach (['association', 'personnel'] as $espace) {
            $this->post('/connexion', ['email' => $benevole->emailconnexion, 'password' => 'CompteTest!2026', 'espace' => $espace])
                ->assertSessionHasErrors('email');
            $this->assertGuest();
        }
    }
}
