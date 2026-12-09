<?php

namespace App\Models;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Compte extends Authenticatable implements MustVerifyEmail
{
    use Notifiable;

    protected $table = 'compte';
    protected $primaryKey = 'idcompte';
    public $timestamps = false;
    protected $rememberTokenName = null;

    protected $fillable = [
        'nom', 'prenom', 'emailconnexion', 'motdepassehache',
        // Histoire 10 : inscription d'un bénévole
        'creele', 'emailvalide', 'majoriteattestee',
        'conditionsaccepteesle', 'confidentialiteaccepeele', 'statut',
    ];

    protected $hidden = ['motdepassehache'];

    protected $casts = [
        'motdepassehache' => 'hashed',
        'creele' => 'datetime',
        'emailvalide' => 'boolean',
        'majoriteattestee' => 'boolean',
        'conditionsaccepteesle' => 'datetime',
        'confidentialiteaccepeele' => 'datetime',
    ];

    public function getAuthPassword()
    {
        return $this->motdepassehache;
    }

    public function benevole(): HasOne
    {
        return $this->hasOne(Benevole::class, 'idcompte', 'idcompte');
    }

    public function associations(): BelongsToMany
    {
        return $this->belongsToMany(Association::class, 'adhesion_membre', 'idcompte', 'idassociation')
            ->withPivot('role', 'actif')
            ->wherePivot('actif', true);
    }

    public function administrateur(): HasOne
    {
        return $this->hasOne(Administrateur::class, 'idcompte', 'idcompte');
    }

    public function peutAcceder(string $espace): bool
    {
        if ($this->statut !== 'ACTIF') {
            return false;
        }

        return match ($espace) {
            'benevole' => $this->benevole()->exists(),
            'association' => $this->associations()->exists(),
            'personnel' => $this->administrateur()->exists(),
            default => false,
        };
    }

    // ---- Histoire 10 : validation de l'adresse e-mail, branchée sur nos colonnes ----

    public function hasVerifiedEmail()
    {
        return (bool) $this->emailvalide;
    }

    public function markEmailAsVerified()
    {
        return $this->forceFill(['emailvalide' => true, 'statut' => 'ACTIF'])->save();
    }

    public function sendEmailVerificationNotification()
    {
        $this->notify(new VerifyEmail);
    }

    public function getEmailForVerification()
    {
        return $this->emailconnexion;
    }

    public function routeNotificationForMail()
    {
        return $this->emailconnexion;
    }
}
