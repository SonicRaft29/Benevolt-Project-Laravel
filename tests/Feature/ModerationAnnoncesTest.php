<?php

namespace Tests\Feature;

use App\Models\Administrateur;
use App\Models\Association;
use App\Models\Compte;
use App\Models\Mission;
use App\Models\OffreMission;
use App\Models\ParametrePlateforme;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class ModerationAnnoncesTest extends TestCase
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

    private function association(?Compte $membre = null): Association
    {
        $association = Association::create([
            'nom' => 'Association '.$this->numero, 'numerornaousiren' => 'W123456789', 'codedomaine' => 'SOLIDARITE',
            'idlieu' => 1, 'statutverification' => 'VERIFIEE',
        ]);
        if ($membre) {
            $membre->associations()->attach($association->idassociation, ['role' => 'ADMINISTRATEUR', 'actif' => true]);
        }

        return $association;
    }

    private function mission(Association $association, string $statut = 'BROUILLON', bool $sensible = false): Mission
    {
        $mission = Mission::create([
            'idassociation' => $association->idassociation, 'idadhesionmembre' => 1, 'titre' => 'Collecte au siège',
            'description' => 'Collecte de dons utiles.', 'nature' => 'REGULIERE', 'modalitepresence' => 'PRESENTIEL',
            'sensible' => $sensible, 'statut' => $statut, 'creele' => now(), 'inscriptiondirecte' => false,
        ]);
        OffreMission::create(['idmission' => $mission->idmission, 'idlieu' => 1]);

        return $mission;
    }

    private function desactiverModeration(Compte $personnel): void
    {
        $this->actingAs($personnel)->put('/administration/parametres', [
            'validation_benevoles' => 1, 'validation_associations' => 1, 'moderation_annonces' => 0, 'motif' => 'Publication directe pour la démo.',
        ])->assertSessionHasNoErrors();
    }

    public function test_par_defaut_une_nouvelle_soumission_attend_la_verification(): void
    {
        $this->assertTrue(ParametrePlateforme::exigeModerationAnnonces());

        $compte = $this->compte();
        $association = $this->association($compte);
        $mission = $this->mission($association);

        $this->actingAs($compte)->post('/missions/'.$mission->idmission.'/soumettre')->assertSessionHasNoErrors();
        $this->assertSame('EN_ATTENTE_MODERATION', $mission->fresh()->statut);
        $this->assertNull($mission->fresh()->publieele);
        $this->assertDatabaseCount('dossier_controle', 1);
    }

    public function test_avec_la_moderation_desactivee_la_soumission_publie_directement(): void
    {
        $personnel = $this->personnel();
        $this->desactiverModeration($personnel);
        $this->assertFalse(ParametrePlateforme::exigeModerationAnnonces());

        $compte = $this->compte();
        $association = $this->association($compte);
        $mission = $this->mission($association);

        $this->actingAs($compte)->post('/missions/'.$mission->idmission.'/soumettre')->assertSessionHasNoErrors();
        $fresh = $mission->fresh();
        $this->assertSame('PUBLIEE', $fresh->statut);
        $this->assertNotNull($fresh->publieele);
        $this->assertNotNull($fresh->soumisele);
        $this->assertDatabaseCount('dossier_controle', 0);

        // La mission est visible publiquement aussitôt.
        $this->get('/missions/'.$mission->idmission)->assertOk();
    }

    public function test_une_mission_sensible_reste_soumise_au_juridique_meme_sans_moderation(): void
    {
        $personnel = $this->personnel();
        $this->desactiverModeration($personnel);

        $compte = $this->compte();
        $association = $this->association($compte);
        $mission = $this->mission($association, 'BROUILLON', true);

        $this->actingAs($compte)->post('/missions/'.$mission->idmission.'/soumettre')->assertSessionHasNoErrors();
        $this->assertSame('EN_ATTENTE_JURIDIQUE', $mission->fresh()->statut);
        $this->assertDatabaseCount('dossier_controle', 1);
    }

    public function test_la_creation_soumise_publie_directement_si_la_moderation_est_desactivee(): void
    {
        $personnel = $this->personnel();
        $this->desactiverModeration($personnel);

        $compte = $this->compte();
        $association = $this->association($compte);

        $this->actingAs($compte)->post('/missions', [
            'idassociation' => $association->idassociation, 'titre' => 'Collecte au siège', 'description' => 'Collecte de dons utiles.',
            'nature' => 'REGULIERE', 'modalitepresence' => 'PRESENTIEL', 'idlieu' => 1, 'statut' => 'EN_ATTENTE_MODERATION',
        ])->assertSessionHasNoErrors();

        $mission = Mission::latest('idmission')->first();
        $this->assertSame('PUBLIEE', $mission->statut);
        $this->assertNotNull($mission->publieele);
        $this->assertDatabaseCount('dossier_controle', 0);
    }

    public function test_le_bouton_admin_exige_le_droit_parametres_et_consigne_le_journal(): void
    {
        $personnel = $this->personnel();
        $this->actingAs($personnel)->get('/administration/parametres')->assertOk()->assertSee('Valider les nouvelles annonces avant publication');

        // Un service sans le droit « parametres » ne peut pas toucher au réglage.
        $this->actingAs($this->personnel('Diffusion'))->put('/administration/parametres', [
            'validation_benevoles' => 1, 'validation_associations' => 1, 'moderation_annonces' => 0, 'motif' => 'test',
        ])->assertForbidden();
        $this->assertTrue(ParametrePlateforme::exigeModerationAnnonces());

        $this->desactiverModeration($personnel);
        $this->assertFalse(ParametrePlateforme::exigeModerationAnnonces());
        $this->assertDatabaseHas('journal_administration', ['action' => 'VALIDATION_INSCRIPTIONS_MODIFIEE']);

        // Réactivation.
        $this->actingAs($personnel)->put('/administration/parametres', [
            'validation_benevoles' => 1, 'validation_associations' => 1, 'moderation_annonces' => 1, 'motif' => 'Réactivation.',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(ParametrePlateforme::exigeModerationAnnonces());
    }
}
