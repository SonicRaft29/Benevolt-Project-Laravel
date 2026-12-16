<?php

namespace Tests\Feature;

use App\Models\Compte;
use App\Notifications\AlerteEngagement;
use App\Notifications\NouveauMessage;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Markdown;
use Tests\TestCase;

class RenduEmailsTest extends TestCase
{
    public function test_la_confirmation_conserve_le_lien_signe_en_html_et_en_texte(): void
    {
        $compte = (new Compte)->forceFill(['idcompte' => 42, 'prenom' => 'Élodie', 'emailconnexion' => 'test@example.test']);
        $mail = (new VerifyEmail)->toMail($compte);
        $html = (string) $mail->render();
        $this->assertStringContainsString('Confirmez votre adresse e-mail', $html);
        $this->assertStringContainsString('Bonjour Élodie', $html);
        $this->assertStringContainsString('background-color: #c92d39', $html);
        $this->assertStringContainsString('max-width: 600px', $html);
        $this->assertSame(2, substr_count($html, 'href="'.e($mail->actionUrl).'"'));
        $texte = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());
        $this->assertStringContainsString($mail->actionUrl, $texte);
        $this->assertStringNotContainsString('<table', $texte);
    }

    public function test_les_extraits_restent_du_texte_et_les_alertes_sans_action_n_ont_pas_de_bouton(): void
    {
        $mail = (new NouveauMessage('Atelier', 'Camille', '<img src="externe">', 'https://example.test/fil'))->toMail(new Compte);
        $html = (string) $mail->render();
        $this->assertStringContainsString('class="bv-excerpt"', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('Lire la conversation', $html);
        $alerte = (new AlerteEngagement('Rappel', 'Votre mission commence demain.'))->toMail(new Compte);
        $html = (string) $alerte->render();
        $this->assertStringContainsString('Votre mission commence demain.', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringNotContainsString('Si le bouton', $html);
    }
}
