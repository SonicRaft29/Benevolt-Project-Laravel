<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class BienvenueInscription extends NotificationAvecPreference
{
    public function __construct(
        public string $prenom,
        public string $espace,
    ) {}

    public function typePreference(): string
    {
        return 'inscription';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Bienvenue sur Benevolt')->greeting('Bonjour '.$this->prenom.',')
            ->line('Votre compte '.$this->espace.' vient d’être créé sur Benevolt. Merci de votre inscription !')
            ->line('Un lien de confirmation a été envoyé à votre adresse e-mail : cliquez dessus pour la vérifier.')
            ->line('Vous recevrez ensuite un message lorsqu’un membre de l’équipe Benevolt aura examiné votre compte.')
            ->action('Se connecter à Benevolt', route('login'))
            ->salutation('L’équipe Benevolt');
    }
}
