<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ligne du journal d'activité (supervision admin). Jamais modifiée.
 */
class JournalActivite extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'journal_activites';

    protected $fillable = [
        'user_id',
        'role',
        'agence_id',
        'action',
        'sujet_type',
        'sujet_id',
        'description',
        'changements',
        'ip',
    ];

    protected $casts = [
        'changements' => 'array',
    ];

    /** Libellés affichés pour les types de sujet. */
    public const SUJETS = [
        'agence' => 'Agence',
        'trajet' => 'Trajet',
        'reservation' => 'Réservation',
        'achat' => 'Achat',
        'billet' => 'Billet',
        'paiement' => 'Paiement',
        'utilisateur' => 'Utilisateur',
        'abonnement' => 'Abonnement',
        'reglement' => 'Règlement agence',
        'compte_mtn' => 'Compte MTN',
        'credit' => 'Crédit',
        'transaction_mtn' => 'Transaction MTN',
        'session' => 'Session',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function agence()
    {
        return $this->belongsTo(Agence::class);
    }

    public function libelleSujet(): string
    {
        return self::SUJETS[$this->sujet_type] ?? (string) $this->sujet_type;
    }
}
