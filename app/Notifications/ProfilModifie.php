<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class ProfilModifie extends NotificationAvecPreference
{
    public function __construct(
        public string $prenom,
        /** @var array<int, string> */
        public array $champModifies = [],
    ) {}

    public function typePreference(): string
    {
        return 'profil';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject('Votre profil a été modifié — Benevolt')->greeting('Bonjour '.$this->prenom.',')
            ->line('Votre profil Benevolt vient d’être modifié.');
        if ($this->champModifies !== []) {
            $message->line('Informations mises à jour : '.implode(', ', $this->champModifies).'.');
        }

        return $message
            ->line('Si vous n’êtes pas à l’origine de cette modification, contactez immédiatement l’équipe Benevolt.')
            ->action('Voir mon profil', route('benevole.profil'))
            ->salutation('L’équipe Benevolt');
    }
}
