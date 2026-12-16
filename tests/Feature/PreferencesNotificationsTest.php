<?php

namespace Tests\Feature;

use App\Models\Benevole;
use App\Models\Compte;
use App\Models\PreferenceNotification;
use App\Notifications\BienvenueInscription;
use App\Notifications\ConnexionEffectuee;
use App\Notifications\NouveauMessage;
use App\Notifications\ProfilModifie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class PreferencesNotificationsTest extends TestCase
{
    private int $numero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        SchemaAdministration::creer();
        Notification::fake();
        DB::table('type_activite')->insert(['codeactivite' => 'COLLECTE', 'libelle' => 'Collecte']);
    }

    private function compteBenevole(array $champs = []): Compte
    {
        $compte = Compte::create(array_merge([
            'nom' => 'Martin', 'prenom' => 'Camille',
            'emailconnexion' => 'prefs'.++$this->numero.'@example.test',
            'creele' => now(), 'statut' => 'ACTIF', 'emailvalide' => true,
            'motdepassehache' => Hash::make('MotDePasse123!'),
        ], $champs));
        Benevole::create(['idcompte' => $compte->idcompte, 'diponible' => true]);

        return $compte;
    }

    private function connexion(Compte $compte): void
    {
        $this->post('/connexion', [
            'email' => $compte->emailconnexion,
            'password' => 'MotDePasse123!',
            'espace' => 'benevole',
        ])->assertRedirect(route('benevole.dashboard'));
    }

    public function test_inscription_benevole_envoie_un_mail_de_bienvenue(): void
    {
        $this->post('/inscription', [
            'prenom' => 'Camille', 'nom' => 'Martin',
            'email' => 'bienvenue@example.test',
            'password' => 'MotDePasse123!', 'password_confirmation' => 'MotDePasse123!',
            'majeur' => '1', 'conditions' => '1',
        ])->assertRedirect(route('inscription.envoyee'));

        $compte = Compte::where('emailconnexion', 'bienvenue@example.test')->firstOrFail();
        Notification::assertSentTo($compte, BienvenueInscription::class);
    }

    public function test_connexion_envoie_un_mail_informatif_par_defaut(): void
    {
        $compte = $this->compteBenevole();

        $this->connexion($compte);

        Notification::assertSentTo($compte, ConnexionEffectuee::class);
    }

    public function test_un_type_desactive_n_envoie_plus_de_mail(): void
    {
        $compte = $this->compteBenevole();
        PreferenceNotification::create(['idcompte' => $compte->idcompte, 'type' => 'connexion', 'actif' => false]);

        $this->connexion($compte);

        Notification::assertNotSentTo($compte, ConnexionEffectuee::class);
    }

    public function test_via_retourne_le_canal_mail_uniquement_si_le_type_est_actif(): void
    {
        $compte = $this->compteBenevole();
        $notification = new ConnexionEffectuee('10/12/2026 à 10:00', '127.0.0.1', 'PHPUnit');
        $message = new NouveauMessage('Mission test', 'Association', 'Bonjour', route('login'));

        // Par défaut (aucune préférence enregistrée) : tout est accepté.
        $this->assertSame(['mail'], $notification->via($compte));
        $this->assertSame(['mail'], $message->via($compte));

        PreferenceNotification::create(['idcompte' => $compte->idcompte, 'type' => 'connexion', 'actif' => false]);
        $compte = $compte->fresh();

        $this->assertSame([], $notification->via($compte));
        $this->assertSame(['mail'], $message->via($compte));
    }

    public function test_la_route_enregistre_les_preferences_pour_tous_les_types(): void
    {
        $compte = $this->compteBenevole();

        $this->actingAs($compte)->put('/mon-compte/notifications', [
            'preferences' => ['message', 'rappel'],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(count(PreferenceNotification::TYPES),
            PreferenceNotification::where('idcompte', $compte->idcompte)->count());
        $this->assertDatabaseHas('preference_notification', ['idcompte' => $compte->idcompte, 'type' => 'message', 'actif' => true]);
        $this->assertDatabaseHas('preference_notification', ['idcompte' => $compte->idcompte, 'type' => 'connexion', 'actif' => false]);

        $compte = $compte->fresh();
        $this->assertTrue($compte->accepteNotification('message'));
        $this->assertFalse($compte->accepteNotification('connexion'));

        $html = view('partials.preferences-notifications', compact('compte'))->render();
        $this->assertSame(count(PreferenceNotification::TYPES), substr_count($html, 'role="switch"'));
        foreach (PreferenceNotification::TYPES as $type => $libelle) {
            $this->assertSame(1, substr_count($html, 'value="'.$type.'"'));
            $this->assertStringContainsString(e($libelle), $html);
            $this->assertSame(in_array($type, ['message', 'rappel'], true),
                str_contains($html, 'value="'.$type.'" checked'));
        }
    }

    public function test_la_route_rejette_un_type_inconnu(): void
    {
        $compte = $this->compteBenevole();

        $this->actingAs($compte)->put('/mon-compte/notifications', [
            'preferences' => ['type_inventé'],
        ])->assertSessionHasErrors('preferences.0');
    }

    private function profil(Compte $compte): void
    {
        $this->actingAs($compte)->put('/espace-benevole/profil', [
            'telephone' => '06 12 34 56 78',
            'presentation' => 'Nouveau texte de présentation',
            'motivation' => 'Toujours motivé',
            'rue' => '12 rue fictive', 'ville' => 'Annecy', 'codepostal' => '74000',
            'latitude' => '45.899247', 'longitude' => '6.129384',
            'domaines' => ['SOLIDARITE'], 'activites' => ['COLLECTE'],
            'disponibilites' => ['JOURNEE_SEMAINE'], 'disponible' => '1',
        ])->assertSessionHasNoErrors();
    }

    public function test_modification_du_profil_envoie_un_mail_informatif(): void
    {
        $compte = $this->compteBenevole();

        $this->profil($compte);

        Notification::assertSentTo($compte, ProfilModifie::class);
    }

    public function test_modification_du_profil_desactivee_n_envoie_plus_de_mail(): void
    {
        $compte = $this->compteBenevole();
        PreferenceNotification::create(['idcompte' => $compte->idcompte, 'type' => 'profil', 'actif' => false]);

        $this->profil($compte);

        Notification::assertNotSentTo($compte, ProfilModifie::class);
    }
}
