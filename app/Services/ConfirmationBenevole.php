<?php

namespace App\Services;

use App\Models\Compte;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Process\Process;
use Throwable;

class ConfirmationBenevole
{
    // Un profil Windows facultatif pour une seule boîte de recette, hors dépôt.
    private function profilLocal(string $email): ?string
    {
        if (! app()->environment('local') || config('mail.default') !== 'log'
            || config('mail.test_recipient') || PHP_OS_FAMILY !== 'Windows' || ! getenv('LOCALAPPDATA')) {
            return null;
        }

        $fichier = getenv('LOCALAPPDATA').'/Benevolt/confirmation.json';
        if (! is_file($fichier)) {
            return null;
        }
        $profil = json_decode(file_get_contents($fichier), true);

        return ($profil['destinataire'] ?? null) === $email ? $fichier : null;
    }

    public function mode(string $email): string
    {
        if ($this->profilLocal($email)) {
            return 'envoi';
        }
        if (in_array(config('mail.default'), ['log', 'array'], true)
            || (app()->environment('local') && config('mail.test_recipient') && config('mail.test_recipient') !== $email)) {
            return 'local';
        }

        return 'envoi';
    }

    public function envoyer(Compte $compte): string
    {
        $email = $compte->emailconnexion;
        $profil = $this->profilLocal($email);
        try {
            if ($profil) {
                if (! in_array(request()->getHost(), ['127.0.0.1', 'localhost'], true)) {
                    return 'erreur';
                }
                $powershell = getenv('SystemRoot').'\System32\WindowsPowerShell\v1.0';
                $process = new Process([
                    $powershell.'\powershell.exe',
                    '-NoProfile', '-NonInteractive', '-Command',
                    '$ErrorActionPreference="Stop"; $p=Get-Content -Raw -LiteralPath $env:PROFIL_BENEVOLT | ConvertFrom-Json; '
                    .'$s=ConvertTo-SecureString $p.secret; [Net.NetworkCredential]::new("",$s).Password',
                ], null, ['PROFIL_BENEVOLT' => $profil, 'PSModulePath' => $powershell.'\Modules']);
                $process->setTimeout(8)->mustRun();
                $identifiants = json_decode(trim($process->getOutput()), true, flags: JSON_THROW_ON_ERROR);
                if ($identifiants['destinataire'] !== $email) {
                    return 'erreur';
                }
                config(['mail.mailers.confirmation_locale' => [
                    'transport' => 'smtp', 'scheme' => 'smtps', 'host' => 'smtp.gmail.com', 'port' => 465,
                    'username' => $identifiants['expediteur'], 'password' => $identifiants['motdepasse'], 'timeout' => 15,
                    'from' => ['address' => $identifiants['expediteur'], 'name' => 'Benevolt'],
                    'to' => ['address' => $email, 'name' => null],
                ]]);
            }
            $compte->sendEmailVerificationNotification();
            if ($profil) {
                Log::info('Confirmation bénévole acceptée par le serveur SMTP local de recette.');
            }

            return $this->mode($email);
        } catch (Throwable $e) {
            Log::warning('Échec de la confirmation bénévole.', ['compte' => $compte->idcompte, 'type' => $e::class]);

            return 'erreur';
        } finally {
            if ($profil) {
                Mail::purge('confirmation_locale');
                config(['mail.mailers.confirmation_locale' => null]);
            }
        }
    }
}
