<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class EngagementRetire extends NotificationAvecPreference
{
    public function __construct(public int $association, public string $mission, public string $texte) {}

    public function typePreference(): string
    {
        return 'retrait';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Mise à jour d’un engagement — Benevolt')->greeting('Bonjour,')
            ->line($this->mission)->line($this->texte)
            ->action('Consulter le suivi', route('association.engagements', $this->association))
            ->salutation('L’équipe Benevolt');
    }
}
