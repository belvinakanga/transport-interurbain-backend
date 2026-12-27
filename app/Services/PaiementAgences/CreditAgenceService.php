<?php

namespace App\Services\PaiementAgences;

use App\Models\Achat;
use App\Models\Agence;
use App\Models\AgenceCreditMouvement;
use App\Models\TransactionMtn;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Crédit Tokende des agences (option 3).
 *
 * L'agence recharge son crédit à l'avance ; la commission de chaque billet
 * vendu en ligne y est déduite. Toute écriture passe par mouvement(), qui
 * verrouille l'agence, écrit une ligne au registre et met à jour le solde.
 */
class CreditAgenceService
{
    public static function solde(Agence $agence): float
    {
        return (float) $agence->fresh()?->credit_solde;
    }

    /** Assez de crédit pour couvrir la commission de cette vente ? */
    public static function couvre(Agence $agence, float $commission): bool
    {
        return self::solde($agence) >= $commission;
    }

    public static function soldeBas(Agence $agence): bool
    {
        return self::solde($agence) < (float) config('tokende.paiement_agences.seuil_alerte', 0);
    }

    /**
     * Déduit la commission d'un achat. Sans effet si elle l'a déjà été.
     *
     * Le solde peut devenir négatif : le passager a déjà payé, la vente est
     * faite. Les ventes suivantes sont alors refusées jusqu'à la recharge.
     */
    public static function debiterCommission(Achat $achat, Agence $agence): ?AgenceCreditMouvement
    {
        $commission = (float) $achat->commission_tokende;
        if ($commission <= 0 || AgenceCreditMouvement::where('type', AgenceCreditMouvement::COMMISSION)->where('achat_id', $achat->id)->exists()) {
            return null;
        }

        return self::unique(fn () => self::mouvement(
            $agence,
            AgenceCreditMouvement::COMMISSION,
            -$commission,
            'Commission — ' . ($achat->reference ?? ('achat #' . $achat->id)),
            achatId: $achat->id,
        ));
    }

    /** Crédite une recharge confirmée par MTN. Sans effet si déjà faite. */
    public static function crediterRecharge(TransactionMtn $transaction): ?AgenceCreditMouvement
    {
        if (AgenceCreditMouvement::where('type', AgenceCreditMouvement::RECHARGE)->where('transaction_mtn_id', $transaction->id)->exists()) {
            return null;
        }

        return self::unique(fn () => self::mouvement(
            $transaction->agence,
            AgenceCreditMouvement::RECHARGE,
            (float) $transaction->montant,
            'Recharge MTN MoMo — ' . $transaction->telephone,
            transactionId: $transaction->id,
            userId: $transaction->user_id,
        ));
    }

    /** Correction manuelle par un administrateur (geste commercial, erreur…). */
    public static function ajuster(Agence $agence, float $montant, string $motif, int $adminId): AgenceCreditMouvement
    {
        return self::mouvement(
            $agence,
            AgenceCreditMouvement::AJUSTEMENT,
            $montant,
            $motif,
            userId: $adminId,
        );
    }

    private static function mouvement(
        Agence $agence,
        string $type,
        float $montant,
        string $libelle,
        ?int $achatId = null,
        ?int $transactionId = null,
        ?int $userId = null,
    ): AgenceCreditMouvement {
        return DB::transaction(function () use ($agence, $type, $montant, $libelle, $achatId, $transactionId, $userId) {
            $verrou = Agence::whereKey($agence->id)->lockForUpdate()->firstOrFail();
            $solde = round((float) $verrou->credit_solde + $montant, 2);

            $ligne = AgenceCreditMouvement::create([
                'agence_id' => $verrou->id,
                'type' => $type,
                'montant' => $montant,
                'solde_apres' => $solde,
                'libelle' => mb_substr($libelle, 0, 255),
                'achat_id' => $achatId,
                'transaction_mtn_id' => $transactionId,
                'user_id' => $userId,
            ]);

            $verrou->forceFill(['credit_solde' => $solde])->saveQuietly();
            $agence->setAttribute('credit_solde', $solde);

            return $ligne;
        });
    }

    /** Dernier garde-fou : un doublon concurrent est ignoré, pas une erreur. */
    private static function unique(callable $ecriture): ?AgenceCreditMouvement
    {
        try {
            return $ecriture();
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
