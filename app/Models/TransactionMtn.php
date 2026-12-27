<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Demande de paiement MTN MoMo (option 3).
 *
 * Cycle : en_attente → reussie → finalisee
 *                    ↘ echouee
 *         reussie → a_rembourser (payé, mais la vente n'a pas pu être créée)
 *         a_rembourser → remboursee (marqué à la main par l'agence ou l'admin)
 *         erreur : MTN a refusé la demande elle-même.
 */
class TransactionMtn extends Model
{
    public const BILLET = 'billet';
    public const RECHARGE = 'recharge';

    public const EN_ATTENTE = 'en_attente';
    public const REUSSIE = 'reussie';
    public const FINALISEE = 'finalisee';
    public const ECHOUEE = 'echouee';
    public const A_REMBOURSER = 'a_rembourser';
    public const REMBOURSEE = 'remboursee';
    public const ERREUR = 'erreur';

    /** Statuts après lesquels on n'interroge plus MTN. */
    public const TERMINAUX = [
        self::FINALISEE,
        self::ECHOUEE,
        self::A_REMBOURSER,
        self::REMBOURSEE,
        self::ERREUR,
    ];

    protected $table = 'transactions_mtn';

    protected $fillable = [
        'reference',
        'objet',
        'statut',
        'agence_id',
        'user_id',
        'trajet_id',
        'reservation_id',
        'achat_id',
        'montant',
        'commission',
        'devise',
        'telephone',
        'corps',
        'mtn_statut',
        'mtn_transaction_id',
        'message',
        'verifie_le',
        'finalise_le',
    ];

    protected $hidden = [
        'corps',
    ];

    protected $casts = [
        'corps' => 'array',
        'montant' => 'float',
        'commission' => 'float',
        'verifie_le' => 'datetime',
        'finalise_le' => 'datetime',
    ];

    public function agence()
    {
        return $this->belongsTo(Agence::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function trajet()
    {
        return $this->belongsTo(Trajet::class);
    }

    public function achat()
    {
        return $this->belongsTo(Achat::class);
    }

    public function estTerminale(): bool
    {
        return in_array($this->statut, self::TERMINAUX, true);
    }

    /** Ce que voient le passager et l'agence. */
    public function libelleStatut(): string
    {
        return match ($this->statut) {
            self::EN_ATTENTE => 'En attente de confirmation',
            self::REUSSIE => 'Paiement reçu, finalisation…',
            self::FINALISEE => 'Confirmé',
            self::ECHOUEE => 'Échoué',
            self::A_REMBOURSER => 'À rembourser',
            self::REMBOURSEE => 'Remboursé',
            self::ERREUR => 'Refusé par MTN',
            default => $this->statut,
        };
    }
}
