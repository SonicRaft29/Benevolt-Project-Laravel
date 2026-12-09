<?php

namespace App\Services;

use App\Models\Compte;
use App\Notifications\DecisionAdministrative;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotifierDecision
{
    public static function apresValidation(?Compte $destinataire, string $objet, string $texte): void
    {
        if (! $destinataire) {
            return;
        }
        DB::afterCommit(function () use ($destinataire, $objet, $texte) {
            try {
                $destinataire->notify(new DecisionAdministrative($objet, $texte));
            } catch (Throwable $exception) {
                // Une panne de messagerie ne remet pas en cause une décision déjà enregistrée.
                Log::warning('Notification administrative non envoyée.', ['idcompte' => $destinataire->idcompte]);
            }
        });
    }
}
