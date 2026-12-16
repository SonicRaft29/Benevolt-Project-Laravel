<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Pendant la recette, aucune notification ne doit atteindre un autre destinataire.
        if ($this->app->environment('local') && config('mail.test_recipient')) {
            Mail::alwaysTo(config('mail.test_recipient'));
            $destinataire = config('mail.test_recipient');
            Event::listen(MessageSending::class, function (MessageSending $evenement) use ($destinataire) {
                $evenement->message->to($destinataire);
                $evenement->message->getHeaders()->remove('Cc');
                $evenement->message->getHeaders()->remove('Bcc');
            });
        }

        // Histoire 10 : mail de validation de l'adresse, en français
        VerifyEmail::toMailUsing(function ($compte, string $url) {
            return (new MailMessage)
                ->subject('Confirmez votre adresse e-mail - Benevolt')
                ->mailer(config('mail.mailers.confirmation_locale.to.address') === $compte->getEmailForVerification()
                    ? 'confirmation_locale' : null)
                ->greeting('Bonjour '.$compte->prenom.' !')
                ->line('Merci pour votre inscription sur Benevolt.')
                ->line('Cliquez sur le bouton ci-dessous pour confirmer votre adresse e-mail.')
                ->action('Confirmer mon adresse', $url)
                ->line('Ce lien est valable 60 minutes.')
                ->salutation("L'équipe Benevolt");
        });
    }
}
