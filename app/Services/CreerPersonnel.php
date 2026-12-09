<?php

namespace App\Services;

use App\Models\Administrateur;
use App\Models\Compte;
use App\Models\JournalAdministration;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreerPersonnel
{
    public function handle(array $data, ?Compte $acteur = null): Compte
    {
        return DB::transaction(function () use ($data, $acteur) {
            if (Compte::whereRaw('LOWER(emailconnexion) = ?', [mb_strtolower(trim($data['email']))])->exists()) {
                throw ValidationException::withMessages(['email' => 'Cette adresse est déjà utilisée. Un compte public ne peut pas être promu depuis ce formulaire.']);
            }
            $compte = Compte::create([
                'nom' => trim($data['nom']), 'prenom' => trim($data['prenom']),
                'emailconnexion' => mb_strtolower(trim($data['email'])), 'motdepassehache' => $data['password'],
                'creele' => now(), 'emailvalide' => true, 'statut' => 'ACTIF',
            ]);
            $personnel = new Administrateur;
            $personnel->forceFill(['idcompte' => $compte->idcompte, 'service' => $data['service']])->save();
            JournalAdministration::noter($acteur, 'PERSONNEL_CREE', 'compte', $compte->idcompte, 'Service : '.$data['service']);

            return $compte;
        });
    }
}
