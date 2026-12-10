<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Compte;
use App\Models\Lieu;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class InscrireAssociation
{
    public function handle(array $data): Compte
    {
        try {
            return DB::transaction(function () use ($data) {
                // Le schéma existant n’impose pas l’unicité du RNA. Ces verrous
                // sérialisent les inscriptions concurrentes pour un même RNA/e-mail.
                if (DB::connection()->getDriverName() === 'pgsql') {
                    foreach (['inscription:email:'.$data['email'], 'inscription:rna:'.$data['rna']] as $key) {
                        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', [$key]);
                    }
                }

                $errors = [];
                if (Association::whereRaw('UPPER(TRIM(numerornaousiren)) = ?', [$data['rna']])->exists()) {
                    $errors['rna'] = 'Cette association possède déjà un compte. Contactez son représentant pour obtenir un accès.';
                }
                if (Compte::whereRaw('LOWER(TRIM(emailconnexion)) = ?', [$data['email']])->exists()) {
                    $errors['email'] = 'Cette adresse e-mail est déjà utilisée. Connectez-vous avec votre compte existant.';
                }
                if ($errors) {
                    throw ValidationException::withMessages($errors);
                }

                $compte = new Compte;
                $compte->forceFill([
                    'nom' => $data['nom'],
                    'prenom' => $data['prenom'],
                    'emailconnexion' => $data['email'],
                    'motdepassehache' => Hash::driver('bcrypt')->make($data['password']),
                    'creele' => now(),
                    'statut' => 'ACTIF',
                    'emailvalide' => false,
                ])->save();

                $lieu = Lieu::create([
                    'ville' => $data['ville'],
                    'codepostal' => $data['codepostal'],
                    'rue' => $data['rue'] ?? null,
                ]);

                $association = Association::create([
                    'nom' => $data['nom_association'],
                    'numerornaousiren' => $data['rna'],
                    'codedomaine' => $data['codedomaine'],
                    'idlieu' => $lieu->idlieu,
                    'emailcontact' => $data['email'],
                    'statutverification' => 'EN_ATTENTE',
                ]);

                $compte->associations()->attach($association->idassociation, [
                    'role' => 'ADMINISTRATEUR',
                    'actif' => true,
                ]);

                app(ValidationInscriptions::class)->enregistrer($compte, 'association', $association);

                return $compte;
            });
        } catch (QueryException $e) {
            // Une autre opération peut avoir créé l’e-mail entre la validation
            // et l’insertion. La transaction a déjà été annulée par Laravel.
            if (($e->errorInfo[0] ?? null) === '23505' && str_contains($e->getMessage(), 'uq_compte_12')) {
                throw ValidationException::withMessages([
                    'email' => 'Cette adresse e-mail est déjà utilisée. Connectez-vous avec votre compte existant.',
                ]);
            }

            throw $e;
        }
    }
}
