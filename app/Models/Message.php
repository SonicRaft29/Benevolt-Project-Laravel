<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $table = 'message';

    protected $primaryKey = 'idmessage';

    public $timestamps = false;

    protected $fillable = [
        'idcompte',
        'idconversation',
        'contenue',
        'date_envoye',
    ];

    protected $casts = [
        'date_envoye' => 'datetime',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'idconversation', 'idconversation');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'idcompte', 'idcompte');
    }
}
