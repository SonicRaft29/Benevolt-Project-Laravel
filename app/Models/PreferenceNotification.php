<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PreferenceNotification extends Model
{
    protected $table = 'preference_notification';

    public $timestamps = false;

    protected $fillable = ['idcompte', 'type', 'actif'];

    protected $casts = ['actif' => 'boolean'];

    // Types d'e-mails informatifs proposés dans les paramètres du compte.
    public const TYPES = [
        'inscription' => 'Inscription et e-mail de bienvenue',
        'connexion' => 'Connexion à mon compte',
        'profil' => 'Modification de mon profil ou de mes coordonnées',
        'candidature' => 'Candidature reçue sur une de mes annonces',
        'engagement' => 'Confirmations de candidature, mises en relation et suivi des participations',
        'accomplie' => 'Mission accomplie et attestation disponible',
        'message' => 'Nouveau message dans la messagerie',
        'retrait' => 'Retrait de candidature, désinscription ou archivage',
        'rappel' => 'Rappels d’échéance (J-3, J-1, J+15…)',
        'decision' => 'Décisions de l’équipe Benevolt et alertes internes',
    ];

    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'idcompte', 'idcompte');
    }
}
