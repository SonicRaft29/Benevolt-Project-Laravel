<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AlerteEngagement extends Notification
{
    public function __construct(
        public string $sujet,
        public string $texte,
        public ?string $url = null,
    ) {}

    public function via(object $notifiable): array
    {
        // Canal mail : en local, MAIL_MAILER=log (aucun envoi réel sans SMTP configuré).
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject($this->sujet)->greeting('Bonjour,')->line($this->texte);
        if ($this->url) {
            $message->action('Consulter', $this->url);
        }

        return $message->salutation('L’équipe Benevolt');
    }
}
