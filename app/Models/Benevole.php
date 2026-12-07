<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Benevole extends Model
{
    protected $table = 'benevole';
    protected $primaryKey = 'idbenevole';
    public $timestamps = false;

    protected $fillable = [
        'idcompte', 'idlieu', 'telephone', 'photo',
        'presentation', 'motivation', 'diponible',
    ];

    protected $casts = ['diponible' => 'boolean'];

    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'idcompte', 'idcompte');
    }

    public function lieu(): BelongsTo
    {
        return $this->belongsTo(Lieu::class, 'idlieu', 'idlieu');
    }

    public function domainesPreferes(): BelongsToMany
    {
        return $this->belongsToMany(Domaine::class, 'preferer_domaine', 'idbenevole', 'codedomaine');
    }

    public function activitesPreferees(): BelongsToMany
    {
        return $this->belongsToMany(TypeActivite::class, 'preferer_activite', 'idbenevole', 'codeactivite');
    }

    public function disponibilites(): HasMany
    {
        return $this->hasMany(Disponibilite::class, 'idbenevole', 'idbenevole');
    }

    public function cheminPhoto(): ?string
    {
        $prefixe = preg_quote('profils-benevoles/'.$this->getKey().'/', '#');

        return is_string($this->photo) && preg_match('#\A'.$prefixe.'[A-Za-z0-9]+\.(?:jpg|jpeg|png|webp)\z#', $this->photo)
            ? $this->photo : null;
    }
}
