<?php

namespace App\Services;

use App\Models\Benevole;

class CompletionProfil
{
    public function calculer(Benevole $benevole): array
    {
        $benevole->loadMissing('lieu', 'domaines', 'activites', 'disponibilites');
        $criteres = [
            ['libelle' => 'Ajouter une photo', 'ancre' => 'photo', 'rempli' => $benevole->photo_url !== null],
            ['libelle' => 'Renseigner votre adresse', 'ancre' => 'rue', 'rempli' => filled($benevole->lieu?->rue) && filled($benevole->lieu?->ville) && filled($benevole->lieu?->codepostal)],
            ['libelle' => 'Renseigner votre téléphone', 'ancre' => 'telephone', 'rempli' => filled($benevole->telephone)],
            ['libelle' => 'Écrire quelques mots sur vous', 'ancre' => 'presentation', 'rempli' => filled(trim($benevole->presentation ?? ''))],
            ['libelle' => 'Préciser vos motivations', 'ancre' => 'motivation', 'rempli' => filled(trim($benevole->motivation ?? ''))],
            ['libelle' => 'Choisir un domaine', 'ancre' => 'domaines', 'rempli' => $benevole->domaines->isNotEmpty()],
            ['libelle' => 'Choisir un type d’activité', 'ancre' => 'activites', 'rempli' => $benevole->activites->isNotEmpty()],
            ['libelle' => 'Indiquer vos disponibilités', 'ancre' => 'disponibilites', 'rempli' => $benevole->disponibilites->isNotEmpty()],
        ];
        $remplis = count(array_filter($criteres, fn ($critere) => $critere['rempli']));

        return ['pourcentage' => (int) round(100 * $remplis / count($criteres)),
            'manquants' => array_values(array_filter($criteres, fn ($critere) => ! $critere['rempli']))];
    }
}
