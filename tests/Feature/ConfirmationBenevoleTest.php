<?php

namespace Tests\Feature;

use App\Models\Benevole;
use App\Models\Compte;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class ConfirmationBenevoleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SchemaAdministration::creer();
        Notification::fake();
    }

    private function compte(string $statut = 'EN_ATTENTE', bool $confirme = false): Compte
    {
        $compte = Compte::create([
            'nom' => 'Martin', 'prenom' => 'Camille', 'creele' => now(),
            'emailconnexion' => strtolower($statut).'@example.test',
            'statut' => $statut, 'emailvalide' => $confirme,
        ]);
        Benevole::create(['idcompte' => $compte->idcompte, 'diponible' => true]);

        return $compte;
    }

    public function test_un_seul_renvoi_par_minute_et_le_lien_confirme_le_compte_existant(): void
    {
        $compte = $this->compte();
        $this->post('/inscription/renvoyer', ['email' => ' EN_ATTENTE@example.test '])
            ->assertRedirect('/inscription/envoyee');
        $this->post('/inscription/renvoyer', ['email' => $compte->emailconnexion])
            ->assertSessionHas('confirmation', 'attente');
        Notification::assertSentToTimes($compte, VerifyEmail::class, 1);
        $this->assertDatabaseCount('compte', 1);
        $this->assertFalse($compte->fresh()->hasVerifiedEmail());
        $lien = Notification::sent($compte, VerifyEmail::class)->first()->toMail($compte)->actionUrl;
        $this->get($lien)->assertOk()->assertSee('Adresse e-mail confirmée');
        $this->assertTrue($compte->fresh()->hasVerifiedEmail());
    }

    public function test_pas_de_renvoi_pour_les_comptes_inconnus_confirmes_ou_bloques(): void
    {
        foreach (['inconnu@example.test', $this->compte('ACTIF', true)->emailconnexion,
            $this->compte('SUSPENDU')->emailconnexion, $this->compte('SUPPRIME')->emailconnexion] as $email) {
            $this->post('/inscription/renvoyer', compact('email'))->assertSessionHas('confirmation', 'local');
        }
        Notification::assertNothingSent();
    }

    public function test_le_mode_journal_ne_promet_pas_un_envoi(): void
    {
        config(['mail.default' => 'log']);
        $compte = $this->compte();
        $this->followingRedirects()->post('/inscription/renvoyer', ['email' => $compte->emailconnexion])
            ->assertOk()->assertSee('Mode de test local')->assertDontSee('Un lien de confirmation a été envoyé');
    }

    public function test_un_lien_expire_propose_un_renvoi_sans_confirmer(): void
    {
        $compte = $this->compte();
        $url = URL::temporarySignedRoute('verification.verify', now()->subMinute(), [
            'id' => $compte->idcompte, 'hash' => sha1($compte->emailconnexion),
        ]);
        $this->get($url)->assertForbidden()->assertSee('Renvoyer le lien');
        $this->assertFalse($compte->fresh()->hasVerifiedEmail());
    }

    public function test_une_panne_de_messagerie_ne_fait_pas_recreer_le_compte(): void
    {
        Notification::swap(new class extends \Illuminate\Support\Testing\Fakes\NotificationFake
        {
            public function send($notifiables, $notification)
            {
                throw new \RuntimeException('Indisponible');
            }
        });
        $this->followingRedirects()->post('/inscription', [
            'prenom' => 'Camille', 'nom' => 'Martin', 'email' => 'camille@example.test',
            'password' => 'MotDePasse123!', 'password_confirmation' => 'MotDePasse123!',
            'majeur' => '1', 'conditions' => '1',
        ])->assertOk()->assertSee('Votre compte a été créé')->assertSee('envoi du lien a échoué');
        $this->assertDatabaseCount('compte', 1);
    }
}
