<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Engagement extends Model
{
    protected $table = 'engagement';

    protected $primaryKey = 'idengagement';

    public $timestamps = false;

    protected $fillable = [
        'idbenevole',
        'idoffremission',
        'date_creation',
    ];

    protected $casts = [
        'date_creation' => 'datetime',
    ];

    public function offre(): BelongsTo
    {
        return $this->belongsTo(OffreMission::class, 'idoffremission', 'idoffremission');
    }

    public function benevole(): BelongsTo
    {
        return $this->belongsTo(Benevole::class, 'idbenevole', 'idbenevole');
    }

    public function inscription(): HasOne
    {
        return $this->hasOne(Inscription::class, 'idengagement', 'idengagement');
    }

    public function candidature(): HasOne
    {
        return $this->hasOne(Candidature::class, 'idengagement', 'idengagement');
    }

    public function participation(): HasOne
    {
        return $this->hasOne(Participation::class, 'idengagement', 'idengagement');
    }

    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class, 'idengagement', 'idengagement');
    }

    public function peutSeDesinscrire(): bool
    {
        // Sujet p. 9 : le bénévole peut se désinscrire « jusqu’à la veille » de la mission,
        // donc tant que le jour du créneau n’est pas atteint.
        return $this->inscription?->statut === 'CONFIRMEE' && ! $this->participation?->date_accomplie
            && $this->offre?->creneau?->debut_creneau?->copy()->startOfDay()->isFuture();
    }

    public function peutRetirerCandidature(): bool
    {
        return in_array($this->candidature?->statut, Candidature::STATUTS_RETIRABLES, true)
            && ! $this->participation?->date_accomplie;
    }
}
