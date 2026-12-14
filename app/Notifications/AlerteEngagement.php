<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class AlerteEngagement extends NotificationAvecPreference
{
    public function __construct(
        public string $sujet,
        public string $texte,
        public ?string $url = null,
        public string $type = 'engagement',
    ) {}

    public function typePreference(): string
    {
        return $this->type;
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
