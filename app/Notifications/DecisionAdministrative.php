<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class DecisionAdministrative extends NotificationAvecPreference
{
    public function __construct(public string $objet, public string $texte) {}

    public function typePreference(): string
    {
        return 'decision';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->objet)->greeting('Bonjour,')
            ->line($this->texte)->action('Accéder à Benevolt', route('login'))
            ->salutation('L’équipe Benevolt');
    }
}
