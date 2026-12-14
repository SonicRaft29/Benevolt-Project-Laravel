<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class ParametrePlateforme extends Model
{
    protected $table = 'parametre_plateforme';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['validation_benevoles' => 'boolean', 'validation_associations' => 'boolean', 'moderation_annonces' => 'boolean'];

    /**
     * Toute nouvelle annonce passe-t-elle d’abord en attente de vérification ?
     * Tant que le réglage n’existe pas, la modération reste active (défaut sûr).
     */
    public static function exigeModerationAnnonces(): bool
    {
        if (! Schema::hasTable('parametre_plateforme') || ! Schema::hasColumn('parametre_plateforme', 'moderation_annonces')) {
            return true;
        }
        $parametres = static::find(1);

        return $parametres === null ? true : (bool) $parametres->moderation_annonces;
    }

    public static function exigeValidation(string $espace): bool
    {
        // Tant que la migration n'est pas appliquée, ne pas autoriser d'inscription sans contrôle.
        abort_unless(Schema::hasTable('validation_compte') && Schema::hasTable('parametre_plateforme'),
            503, 'Les inscriptions sont temporairement indisponibles pendant la mise à jour de la plateforme.');

        $parametres = static::findOrFail(1);

        return $espace === 'association' ? $parametres->validation_associations : $parametres->validation_benevoles;
    }
}
