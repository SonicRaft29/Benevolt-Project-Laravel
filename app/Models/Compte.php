<?php

namespace App\Models;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class Compte extends Authenticatable implements MustVerifyEmail
{
    use Notifiable;

    public const STATUTS = [
        'ACTIF' => 'Actif',
        'EN_ATTENTE' => 'En attente',
        'SUSPENDU' => 'Suspendu',
        'REFUSE' => 'Refusé',
    ];

    // État de suppression logique, non proposé parmi les statuts modifiables.
    public const STATUT_SUPPRIME = 'SUPPRIME';

    public function estSupprime(): bool
    {
        return $this->statut === self::STATUT_SUPPRIME;
    }

    public function scopeNonSupprimes(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('statut')->orWhere('statut', '<>', self::STATUT_SUPPRIME));
    }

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

    public function validation(): HasOne
    {
        return $this->hasOne(ValidationCompte::class, 'idcompte', 'idcompte');
    }

    public function preferencesNotifications(): HasMany
    {
        return $this->hasMany(PreferenceNotification::class, 'idcompte', 'idcompte');
    }

    /** @var array<string, bool>|null Cache des préférences lues pendant la requête. */
    protected ?array $cachePreferences = null;

    // Préférence d'envoi des e-mails informatifs : par défaut tout est accepté (opt-out).
    // Si la table n'existe pas encore (migration non appliquée), on laisse passer.
    public function accepteNotification(string $type): bool
    {
        if ($this->cachePreferences === null) {
            $this->cachePreferences = [];
            try {
                if (Schema::hasTable('preference_notification')) {
                    $this->cachePreferences = $this->preferencesNotifications()
                        ->pluck('actif', 'type')->map(fn ($v) => (bool) $v)->all();
                }
            } catch (\Throwable $e) {
                $this->cachePreferences = [];
            }
        }

        return $this->cachePreferences[$type] ?? true;
    }

    public function reinitialiserCachePreferences(): void
    {
        $this->cachePreferences = null;
    }

    public function peutAdministrer(string $fonction): bool
    {
        return $this->statut === 'ACTIF' && ($this->administrateur()->first()?->autorise($fonction) ?? false);
    }

    public function peutAcceder(string $espace): bool
    {
        if ($this->statut !== 'ACTIF') {
            return false;
        }

        return match ($espace) {
            'benevole' => $this->benevole()->exists(),
            'association' => $this->associations()->where('statutverification', 'VERIFIEE')->exists(),
            'personnel' => $this->administrateur()->exists(),
            default => false,
        };
    }

    public function peutConsulterAttenteAssociation(): bool
    {
        // Une session d’attente donne uniquement accès au suivi, jamais à la gestion des missions.
        return in_array($this->statut, ['ACTIF', 'EN_ATTENTE'], true)
            && $this->associations()->where(fn ($q) => $q->whereNull('statutverification')
                ->orWhere('statutverification', '<>', 'VERIFIEE'))->exists();
    }

    // ---- Histoire 10 : validation de l'adresse e-mail, branchée sur nos colonnes ----

    public function hasVerifiedEmail()
    {
        return (bool) $this->emailvalide;
    }

    public function markEmailAsVerified()
    {
        return DB::transaction(function () {
            $compte = static::lockForUpdate()->findOrFail($this->idcompte);
            if ($compte->estSupprime()) {
                return false;
            }
            $validation = Schema::hasTable('validation_compte') ? $compte->validation()->first() : null;
            $autorisee = ! $validation || in_array($validation->statut, ['APPROUVEE', 'NON_REQUISE'], true);
            $compte->emailvalide = true;
            // La confirmation de l'e-mail ne doit contourner ni la modération ni une suspension.
            if ($compte->statut === 'EN_ATTENTE' && $autorisee) {
                $compte->statut = 'ACTIF';
            }
            $resultat = $compte->save();
            $this->setRawAttributes($compte->getAttributes(), true);

            return $resultat;
        });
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
