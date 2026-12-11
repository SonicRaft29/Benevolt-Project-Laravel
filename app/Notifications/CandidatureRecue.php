<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CandidatureRecue extends Notification
{
    public function __construct(
        public int $association,
        public int $conversation,
        public string $mission,
        public string $benevole,
        public string $extrait,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Nouvelle candidature — Benevolt')->greeting('Bonjour,')
            ->line($this->benevole.' se porte volontaire pour « '.$this->mission.' ».')
            ->line('« '.$this->extrait.' »')
            ->action('Lire la candidature', route('association.mises-en-relation.show', [$this->association, $this->conversation]))
            ->salutation('L’équipe Benevolt');
    }
}
