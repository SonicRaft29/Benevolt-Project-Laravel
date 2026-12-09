<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailRecetteTest extends TestCase
{
    public function test_le_mode_recette_force_un_seul_destinataire_et_retire_cc_et_bcc(): void
    {
        $this->app['env'] = 'local';
        config(['mail.default' => 'array', 'mail.test_recipient' => 'recette@gmail.com', 'mail.from.address' => 'recette@gmail.com']);
        Mail::purge();
        (new AppServiceProvider($this->app))->boot();
        Mail::raw('Essai sans envoi réseau.', function ($message) {
            $message->to('personne@example.test')->cc('copie@example.test')->bcc('cache@example.test')->subject('Recette');
        });
        $message = Mail::getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertSame(['recette@gmail.com'], array_map(fn ($adresse) => $adresse->getAddress(), $message->getTo()));
        $this->assertSame([], $message->getCc());
        $this->assertSame([], $message->getBcc());

        // Même un mailer explicitement nommé passe par le garde-fou des destinataires.
        Mail::mailer('array')->raw('Second essai local.', fn ($message) => $message->to('autre@example.test')->subject('Recette'));
        $dernier = Mail::getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertSame('recette@gmail.com', $dernier->getTo()[0]->getAddress());
    }

    public function test_la_commande_denvoi_refuse_une_configuration_non_smtp_ou_sans_destinataire_de_recette(): void
    {
        config(['mail.default' => 'array', 'mail.test_recipient' => null]);
        $this->artisan('mail:tester')->assertFailed();
    }
}
