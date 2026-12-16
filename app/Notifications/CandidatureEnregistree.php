<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class CandidatureEnregistree extends NotificationAvecPreference
{
    public function __construct(
        public int $engagement,
        public string $mission,
        public string $association,
        public string $extrait,
        public bool $enInstruction,
    ) {}

    public function typePreference(): string
    {
        return 'engagement';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Votre candidature a été enregistrée — Benevolt')
            ->greeting('Bonjour,')
            ->line('Vous avez proposé votre aide à '.$this->association.' pour la mission « '.$this->mission.' ».')
            ->line($this->enInstruction
                ? 'Votre candidature doit être examinée avant de pouvoir être transmise à l’association.'
                : 'Votre message a été transmis à l’association. Vous pourrez lire sa réponse dans votre messagerie.')
            ->line('Votre message : « '.$this->extrait.' »')
            ->action('Retrouver ma conversation', route('benevole.engagements.conversation', $this->engagement))
            ->salutation('L’équipe Benevolt');
    }
}
