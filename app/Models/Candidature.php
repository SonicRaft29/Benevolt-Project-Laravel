<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Candidature extends Model
{
    public const STATUTS_RETIRABLES = ['EN_COURS', 'ACCEPTEE', 'ENVOYEE', 'PARTICIPATION_VALIDEE'];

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
        'message_initial',
        'motif_archivage',
    ];

    protected $casts = [
        'date_transmise' => 'datetime',
        'date_premier_echange' => 'datetime',
    ];

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class, 'idengagement', 'idengagement');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'idconversation', 'idconversation');
    }
}
