<?php

namespace App\Console\Commands;

use App\Models\Administrateur;
use App\Services\CreerPersonnel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreerComptePersonnel extends Command
{
    protected $signature = 'personnel:creer {email} {--service=Administration} {--nom=} {--prenom=}';

    protected $description = 'Créer un accès interne Benevolt avec saisie masquée du mot de passe';

    public function handle(CreerPersonnel $service): int
    {
        $data = [
            'email' => mb_strtolower(trim($this->argument('email'))), 'service' => $this->option('service'),
            'nom' => $this->option('nom') ?: $this->ask('Nom'), 'prenom' => $this->option('prenom') ?: $this->ask('Prénom'),
            'password' => $this->secret('Mot de passe (12 caractères minimum, majuscule, minuscule, chiffre, symbole)'),
            'password_confirmation' => $this->secret('Confirmez le mot de passe'),
        ];
        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:254'], 'service' => ['required', Rule::in(array_keys(Administrateur::SERVICES))],
            'nom' => ['required', 'string', 'max:150'], 'prenom' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols(),
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 72) {
                        $fail('Le mot de passe ne doit pas dépasser 72 octets.');
                    }
                }],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $erreur) {
                $this->error($erreur);
            }

            return self::FAILURE;
        }
        $service->handle($data);
        $this->info('Accès interne créé. Connexion : /connexion?espace=personnel');

        return self::SUCCESS;
    }
}
