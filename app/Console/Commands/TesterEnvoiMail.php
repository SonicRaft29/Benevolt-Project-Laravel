<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class TesterEnvoiMail extends Command
{
    protected $signature = 'mail:tester';

    protected $description = 'Envoyer un message technique uniquement à la boîte de recette configurée';

    public function handle(): int
    {
        $destinataire = config('mail.test_recipient');
        if (! app()->environment('local') || config('mail.default') !== 'smtp'
            || ! filter_var($destinataire, FILTER_VALIDATE_EMAIL)
            || $destinataire !== config('mail.mailers.smtp.username')
            || $destinataire !== config('mail.from.address')) {
            $this->error('L’envoi est réservé à la configuration SMTP de recette avec destinataire unique.');

            return self::FAILURE;
        }
        try {
            Mail::raw('Ce message confirme un essai technique de la configuration e-mail Benevolt. Les notifications de recette sont dirigées uniquement vers cette boîte.',
                fn ($message) => $message->to($destinataire)->subject('Benevolt - Test de configuration e-mail'));
        } catch (Throwable $exception) {
            $this->error('Échec de l’envoi SMTP. Vérifiez le mot de passe d’application et la connexion réseau. Aucun secret n’est affiché.');

            return self::FAILURE;
        }
        $this->info('Message accepté par le serveur SMTP pour '.$destinataire.'. Vérifiez la boîte de réception et les indésirables.');

        return self::SUCCESS;
    }
}
