<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;

class Candidature extends Model
{
    public const STATUTS_RETIRABLES = ['EN_COURS', 'ACCEPTEE', 'ENVOYEE', 'PARTICIPATION_VALIDEE'];

    /** Libellés attendus par le cahier des charges (sujet, p. 10 et III.2 p. 23). */
    public const LIBELLES_STATUTS = [
        'EN_COURS' => 'Candidature envoyée',
        'ENVOYEE' => 'Candidature envoyée',
        'ACCEPTEE' => 'En cours d’échange',
        'PARTICIPATION_VALIDEE' => 'Participation validée',
        'ARCHIVEE' => 'Candidature archivée',
        'REFUSEE' => 'Candidature refusée',
    ];

    protected $table = 'candidature';

    protected $primaryKey = 'idengagement';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = [
        'idengagement',
        'idconversation',
        'statut',
        'etat_instruction',
        'date_transmise',
        'date_premier_echange',
        'message_initial',
        'motif_archivage',
        'avis_juridique',
        'date_avis_juridique',
    ];

    protected $casts = [
        'date_transmise' => 'datetime',
        'date_premier_echange' => 'datetime',
        'date_avis_juridique' => 'datetime',
    ];

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class, 'idengagement', 'idengagement');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'idconversation', 'idconversation');
    }

    public function benevole(): HasOneThrough
    {
        return $this->hasOneThrough(Benevole::class, Engagement::class, 'idengagement', 'idbenevole', 'idengagement', 'idbenevole');
    }

    /** Une candidature n’est visible de l’association qu’une fois transmise (mission sensible : instruction traitée). */
    public function estTransmise(): bool
    {
        if ($this->date_transmise === null) {
            return false;
        }
        $mission = $this->engagement?->offre?->mission;

        return ! ($mission?->sensible && $this->etat_instruction !== 'TRAITEE');
    }
}
