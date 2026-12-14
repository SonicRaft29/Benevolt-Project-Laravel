<?php

namespace App\Http\Controllers;

use App\Models\AdhesionMembre;
use App\Models\Association;
use App\Support\Binaire;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class LogoAssociationController extends Controller
{
    public function update(Request $request, Association $association)
    {
        $compte = $request->user();
        abort_unless(AdhesionMembre::where('idcompte', $compte->idcompte)->where('idassociation', $association->idassociation)
            ->where('actif', true)->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])->exists(), 403);
        if ($association->statutverification !== 'VERIFIEE') {
            return redirect()->route('association.attente');
        }
        // Upload refusé par PHP (taille) : on signale une erreur claire au lieu d'échouer en 500.
        $fichier = $request->file('logo');
        if ($fichier !== null && ! $fichier->isValid()) {
            throw ValidationException::withMessages(['logo' => 'Le logo n’a pas pu être envoyé ('.$fichier->getErrorMessage().'). Choisissez une image plus légère.']);
        }
        $request->validate(['logo' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:5120']]);
        // Les octets sont aussi écrits en base (media_association.contenu) : la base partagée
        // suffit alors à servir le logo sur tous les postes, sans le dossier storage (gitignored).
        $contenu = file_get_contents($fichier->getRealPath());
        $mime = $fichier->getMimeType();
        $chemin = $fichier->store('logos', 'public');
        abort_unless($chemin, 500, 'Le logo n’a pas pu être enregistré.');
        try {
            $ancien = DB::transaction(function () use ($association, $compte, $chemin, $contenu, $mime) {
                $association = Association::lockForUpdate()->findOrFail($association->idassociation);
                abort_unless($compte->fresh()->peutAcceder('association') && $association->statutverification === 'VERIFIEE', 403);
                abort_unless(AdhesionMembre::where('idcompte', $compte->idcompte)->where('idassociation', $association->idassociation)
                    ->where('actif', true)->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])->lockForUpdate()->first(), 403);
                $logo = $association->logo()->first();
                $ancien = $logo?->ressource;
                // Colonne bytea : les octets bruts doivent être encodés en hex sur PostgreSQL.
                $contenuBinaire = Binaire::pourColonneBinaire($contenu);
                if ($logo) {
                    $logo->update(['ressource' => $chemin, 'contenu' => $contenuBinaire, 'contenu_mime' => $mime]);
                } else {
                    $association->logo()->create(['type' => 'LOGO', 'ressource' => $chemin, 'accordgalerie' => false,
                        'contenu' => $contenuBinaire, 'contenu_mime' => $mime]);
                }

                return $ancien;
            });
        } catch (Throwable $erreur) {
            Storage::disk('public')->delete($chemin);
            throw $erreur;
        }
        if ($ancien && str_starts_with($ancien, 'logos/')) {
            try {
                if (! \App\Models\MediaAssociation::where('ressource', $ancien)->exists()) {
                    Storage::disk('public')->delete($ancien);
                }
            } catch (Throwable $erreur) {
                Log::warning('Ancien logo non nettoyé.', ['idassociation' => $association->idassociation]);
            }
        }

        return redirect()->route('association.dashboard')->with('status', 'Le logo de votre association a été mis à jour.');
    }
}
