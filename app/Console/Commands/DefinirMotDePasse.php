<?php

namespace App\Console\Commands;

use App\Models\Compte;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class DefinirMotDePasse extends Command
{
    protected $signature = 'compte:mot-de-passe {email : Adresse e-mail du compte existant}';
    protected $description = 'Définir un mot de passe bcrypt sur un compte existant, sans changer son statut';

    public function handle(): int
    {
        $compte = Compte::whereRaw('LOWER(emailconnexion) = ?', [mb_strtolower(trim($this->argument('email')))])->first();

        if (! $compte) {
            $this->error('Aucun compte ne correspond à cette adresse e-mail.');

            return self::FAILURE;
        }

        $password = $this->secret('Nouveau mot de passe (au moins 8 caractères, au plus 72 octets)');
        $confirmation = $this->secret('Confirmez le mot de passe');

        if (! is_string($password) || mb_strlen($password) < 8 || strlen($password) > 72) {
            $this->error('Le mot de passe doit contenir au moins 8 caractères et au plus 72 octets.');

            return self::FAILURE;
        }

        if ($password !== $confirmation) {
            $this->error('Les deux saisies ne correspondent pas.');

            return self::FAILURE;
        }

        $compte->motdepassehache = Hash::driver('bcrypt')->make($password);
        $compte->save();
        $this->info('Le mot de passe bcrypt a été enregistré. Le statut du compte est inchangé.');

        return self::SUCCESS;
    }
}
