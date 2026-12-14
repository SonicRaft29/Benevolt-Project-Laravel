<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

// Notification e-mail soumise aux préférences du compte : si le type est désactivé
// dans les paramètres, aucun canal n'est renvoyé et aucun mail n'est envoyé.
abstract class NotificationAvecPreference extends Notification
{
    abstract public function typePreference(): string;

    public function via(object $notifiable): array
    {
        $accepte = method_exists($notifiable, 'accepteNotification')
            ? $notifiable->accepteNotification($this->typePreference())
            : true;

        return $accepte ? ['mail'] : [];
    }
}
