<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NouveauMessage extends Notification
{
    public function __construct(
        public string $mission,
        public string $auteur,
        public string $extrait,
        public string $urlConversation,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Nouveau message — Benevolt')->greeting('Bonjour,')
            ->line($this->auteur.' vous a écrit au sujet de « '.$this->mission.' ».')
            ->line('« '.$this->extrait.' »')
            ->action('Lire la conversation', $this->urlConversation)
            ->salutation('L’équipe Benevolt');
    }
}
