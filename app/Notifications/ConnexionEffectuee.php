<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class ConnexionEffectuee extends NotificationAvecPreference
{
    public function __construct(
        public string $quand,
        public string $ip,
        public string $navigateur,
    ) {}

    public function typePreference(): string
    {
        return 'connexion';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Nouvelle connexion à votre compte — Benevolt')->greeting('Bonjour,')
            ->line('Une connexion à votre compte Benevolt a eu lieu le '.$this->quand.'.')
            ->line('Adresse IP : '.$this->ip.' — navigateur : '.$this->navigateur)
            ->line('Si vous n’êtes pas à l’origine de cette connexion, changez votre mot de passe et contactez l’équipe Benevolt.')
            ->action('Accéder à mon espace', route('login'))
            ->salutation('L’équipe Benevolt');
    }
}
