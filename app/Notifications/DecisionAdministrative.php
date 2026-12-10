<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DecisionAdministrative extends Notification
{
    public function __construct(public string $objet, public string $texte) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->objet)->greeting('Bonjour,')
            ->line($this->texte)->action('Accéder à Benevolt', route('login'))
            ->salutation('L’équipe Benevolt');
    }
}
