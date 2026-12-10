<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class ParametrePlateforme extends Model
{
    protected $table = 'parametre_plateforme';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['validation_benevoles' => 'boolean', 'validation_associations' => 'boolean'];

    public static function exigeValidation(string $espace): bool
    {
        // Tant que la migration n'est pas appliquée, ne pas autoriser d'inscription sans contrôle.
        abort_unless(Schema::hasTable('validation_compte') && Schema::hasTable('parametre_plateforme'),
            503, 'Les inscriptions sont temporairement indisponibles pendant la mise à jour de la plateforme.');

        $parametres = static::findOrFail(1);

        return $espace === 'association' ? $parametres->validation_associations : $parametres->validation_benevoles;
    }
}
