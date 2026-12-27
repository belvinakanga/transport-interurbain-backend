<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Compte marchand MTN MoMo d'une agence (option 3).
 *
 * Les clés sont chiffrées en base et masquées à la sérialisation : elles ne
 * doivent jamais sortir dans une réponse JSON ni dans un journal.
 */
class AgenceCompteMtn extends Model
{
    protected $table = 'agence_comptes_mtn';

    protected $fillable = [
        'agence_id',
        'numero_marchand',
        'subscription_key',
        'api_user',
        'api_key',
        'actif',
        'verifie_le',
        'derniere_erreur',
    ];

    protected $hidden = [
        'subscription_key',
        'api_user',
        'api_key',
    ];

    protected $casts = [
        'subscription_key' => 'encrypted',
        'api_user' => 'encrypted',
        'api_key' => 'encrypted',
        'actif' => 'boolean',
        'verifie_le' => 'datetime',
    ];

    public function agence()
    {
        return $this->belongsTo(Agence::class);
    }

    /** Un compte ne sert à encaisser qu'une fois vérifié et activé. */
    public function utilisable(): bool
    {
        return $this->actif && $this->verifie_le !== null;
    }

    /** « ••••wxyz » : assez pour reconnaître une clé, pas pour l'utiliser. */
    public static function masquer(?string $valeur): string
    {
        if (!$valeur) {
            return '—';
        }

        return strlen($valeur) <= 12
            ? '••••'
            : '••••' . substr($valeur, -4);
    }
}
