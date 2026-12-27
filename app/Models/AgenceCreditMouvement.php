<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ligne du registre de crédit d'une agence (option 3). Jamais modifiée.
 */
class AgenceCreditMouvement extends Model
{
    public const RECHARGE = 'recharge';
    public const COMMISSION = 'commission';
    public const AJUSTEMENT = 'ajustement';

    protected $fillable = [
        'agence_id',
        'type',
        'montant',
        'solde_apres',
        'libelle',
        'achat_id',
        'transaction_mtn_id',
        'user_id',
    ];

    protected $casts = [
        'montant' => 'float',
        'solde_apres' => 'float',
    ];

    public function agence()
    {
        return $this->belongsTo(Agence::class);
    }

    public function achat()
    {
        return $this->belongsTo(Achat::class);
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
