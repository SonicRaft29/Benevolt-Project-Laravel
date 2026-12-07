<?php

namespace App\Services;

use App\Models\Benevole;
use App\Models\Lieu;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use Throwable;

class EnregistrerProfilBenevole
{
    public function handle(Benevole $benevole, array $donnees, ?UploadedFile $photo = null): void
    {
        $nouvellePhoto = null;
        if ($photo) {
            $nouvellePhoto = $photo->store('profils-benevoles/'.$benevole->idbenevole, 'local');
            if (! $nouvellePhoto) {
                throw ValidationException::withMessages(['photo' => 'La photo n’a pas pu être enregistrée. Réessayez.']);
            }
        }

        $anciennePhoto = null;
        try {
            DB::transaction(function () use ($benevole, $donnees, $nouvellePhoto, &$anciennePhoto) {
                $profil = Benevole::whereKey($benevole->idbenevole)->lockForUpdate()->firstOrFail();
                $anciennePhoto = $profil->cheminPhoto();
                $lieu = $profil->lieu;
                $adresse = [
                    'rue' => $donnees['rue'] ?? null,
                    'ville' => $donnees['ville'] ?? null,
                    'codepostal' => $donnees['codepostal'] ?? null,
                ];
                if (! $adresse['ville'] && ! $adresse['codepostal'] && ! $adresse['rue']) {
                    $profil->idlieu = null;
                } elseif (! $lieu || collect($adresse)->contains(fn ($valeur, $champ) => (string) $lieu->{$champ} !== (string) $valeur)) {
                    // Un lieu peut aussi être utilisé par une mission ou une association.
                    // Créer une adresse propre au profil sans altérer ces références.
                    $profil->idlieu = Lieu::create($adresse)->idlieu;
                }

                $profil->fill([
                    'telephone' => $donnees['telephone'] ?? null,
                    'presentation' => $donnees['presentation'] ?? null,
                    'motivation' => $donnees['motivation'] ?? null,
                    'diponible' => (bool) $donnees['disponible'],
                ]);
                if ($nouvellePhoto) {
                    $profil->photo = $nouvellePhoto;
                } elseif ($donnees['supprimer_photo'] ?? false) {
                    $profil->photo = null;
                }
                $profil->save();
                $profil->domainesPreferes()->sync($donnees['domaines'] ?? []);
                $profil->activitesPreferees()->sync($donnees['activites'] ?? []);
                $profil->disponibilites()->delete();
                foreach ($donnees['disponibilites'] ?? [] as $creneau) {
                    [$jour, $periode] = explode('|', $creneau);
                    $profil->disponibilites()->create(['jours' => $jour, 'periode' => $periode]);
                }
            });
        } catch (Throwable $e) {
            if ($nouvellePhoto) {
                $this->supprimerPhoto($nouvellePhoto);
            }
            throw $e;
        }

        if ($anciennePhoto && ($nouvellePhoto || ($donnees['supprimer_photo'] ?? false))) {
            $this->supprimerPhoto($anciennePhoto);
        }
    }

    private function supprimerPhoto(string $chemin): void
    {
        try {
            Storage::disk('local')->delete($chemin);
        } catch (FilesystemException $e) {
            // Une erreur de nettoyage ne doit pas masquer l’enregistrement du profil.
            report($e);
        }
    }
}
