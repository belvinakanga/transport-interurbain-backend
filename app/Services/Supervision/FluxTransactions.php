<?php

namespace App\Services\Supervision;

use App\Models\Achat;
use App\Models\Agence;
use App\Models\AgenceCreditMouvement;
use App\Models\Paiement;
use App\Models\TransactionMtn;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Toutes les opérations d'argent de la plateforme, dans un format commun :
 * ventes (achats), paiements OpenPay, transactions MTN (billets, recharges)
 * et mouvements du crédit des agences.
 *
 * Lecture seule. Chaque source est bornée à la période demandée.
 */
class FluxTransactions
{
    public const TYPES = [
        'vente' => 'Vente de billets',
        'paiement' => 'Paiement OpenPay',
        'mtn_billet' => 'MTN — billet',
        'mtn_recharge' => 'MTN — recharge crédit',
        'credit' => 'Mouvement de crédit',
    ];

    /** Au-delà, la source est tronquée : affiner la période ou les filtres. */
    private const MAX_PAR_SOURCE = 5000;

    /**
     * @param array{du?: Carbon, au?: Carbon, type?: ?string, agence_id?: ?int, statut?: ?string, q?: ?string} $f
     */
    public function lister(array $f): Collection
    {
        $du = ($f['du'] ?? now()->subDays(30))->copy()->startOfDay();
        $au = ($f['au'] ?? now())->copy()->endOfDay();
        $type = $f['type'] ?? null;
        $agenceId = $f['agence_id'] ?? null;

        $agences = Agence::pluck('nom_agence', 'id');
        $lignes = collect();

        if (!$type || $type === 'vente') {
            $lignes = $lignes->merge($this->ventes($du, $au, $agenceId, $agences));
        }
        if (!$type || $type === 'paiement') {
            $lignes = $lignes->merge($this->paiements($du, $au, $agenceId, $agences));
        }
        if (Schema::hasTable('transactions_mtn')) {
            if (!$type || in_array($type, ['mtn_billet', 'mtn_recharge'], true)) {
                $lignes = $lignes->merge($this->mtn($du, $au, $agenceId, $agences, $type));
            }
            if (!$type || $type === 'credit') {
                $lignes = $lignes->merge($this->credit($du, $au, $agenceId, $agences));
            }
        }

        if (!empty($f['statut'])) {
            $lignes = $lignes->where('famille', $f['statut']);
        }

        if (!empty($f['q'])) {
            $q = mb_strtolower(trim($f['q']));
            $lignes = $lignes->filter(fn ($l) => str_contains(
                mb_strtolower($l['reference'] . ' ' . $l['client'] . ' ' . $l['telephone'] . ' ' . $l['agence'] . ' ' . $l['detail']),
                $q,
            ));
        }

        return $lignes->sortByDesc('date')->values();
    }

    /** ok | attente | echec | neutre */
    public static function famille(?string $statut): string
    {
        $s = mb_strtolower(trim((string) $statut));

        return match (true) {
            in_array($s, ['payé', 'paye', 'payée', 'finalisee', 'success', 'successful', 'completed', 'confirmé'], true) => 'ok',
            in_array($s, ['en attente', 'en_attente', 'reussie', 'pending', 'initiated'], true) => 'attente',
            in_array($s, ['échoué', 'echoue', 'echouee', 'erreur', 'failed', 'cancelled', 'canceled', 'rejected', 'expired', 'annulé', 'annulée', 'a_rembourser'], true) => 'echec',
            default => 'neutre',
        };
    }

    private function ventes(Carbon $du, Carbon $au, ?int $agenceId, Collection $agences): Collection
    {
        return Achat::with(['user:id,name', 'trajet:id,agence_id,depart,arrivee'])
            ->whereBetween('created_at', [$du, $au])
            ->when($agenceId, fn ($q) => $q->whereHas('trajet', fn ($t) => $t->where('agence_id', $agenceId)))
            ->latest()->limit(self::MAX_PAR_SOURCE)->get()
            ->map(fn (Achat $a) => $this->ligne(
                $a->created_at, 'vente', $a->reference ?? "#{$a->id}", $a->trajet?->agence_id, $agences,
                $a->user?->name, null, (float) $a->montant, $a->statut,
                $a->trajet ? "{$a->trajet->depart} → {$a->trajet->arrivee} · commission " . number_format((float) $a->commission_tokende, 0, ',', ' ') : '',
            ));
    }

    private function paiements(Carbon $du, Carbon $au, ?int $agenceId, Collection $agences): Collection
    {
        return Paiement::with(['reservation:id,user_id,trajet_id', 'reservation.user:id,name', 'reservation.trajet:id,agence_id'])
            ->whereBetween('created_at', [$du, $au])
            ->when($agenceId, fn ($q) => $q->whereHas('reservation.trajet', fn ($t) => $t->where('agence_id', $agenceId)))
            ->latest()->limit(self::MAX_PAR_SOURCE)->get()
            ->map(fn (Paiement $p) => $this->ligne(
                $p->created_at, 'paiement', $p->openpay_reference ?? "#{$p->id}", $p->reservation?->trajet?->agence_id, $agences,
                $p->reservation?->user?->name, $p->payment_phone_number, (float) $p->montant, $p->statut,
                trim(($p->provider ?? '') . ' ' . ($p->mode_paiement ?? '')),
            ));
    }

    private function mtn(Carbon $du, Carbon $au, ?int $agenceId, Collection $agences, ?string $type): Collection
    {
        return TransactionMtn::with('user:id,name')
            ->whereBetween('created_at', [$du, $au])
            ->when($agenceId, fn ($q) => $q->where('agence_id', $agenceId))
            ->when($type === 'mtn_billet', fn ($q) => $q->where('objet', TransactionMtn::BILLET))
            ->when($type === 'mtn_recharge', fn ($q) => $q->where('objet', TransactionMtn::RECHARGE))
            ->latest()->limit(self::MAX_PAR_SOURCE)->get()
            ->map(fn (TransactionMtn $t) => $this->ligne(
                $t->created_at, $t->objet === TransactionMtn::RECHARGE ? 'mtn_recharge' : 'mtn_billet',
                $t->mtn_transaction_id ?: substr($t->reference, 0, 8), $t->agence_id, $agences,
                $t->user?->name, $t->telephone, (float) $t->montant, $t->statut,
                $t->libelleStatut() . ($t->message ? ' — ' . $t->message : ''),
            ));
    }

    private function credit(Carbon $du, Carbon $au, ?int $agenceId, Collection $agences): Collection
    {
        return AgenceCreditMouvement::with('auteur:id,name')
            ->whereBetween('created_at', [$du, $au])
            ->when($agenceId, fn ($q) => $q->where('agence_id', $agenceId))
            ->latest()->limit(self::MAX_PAR_SOURCE)->get()
            ->map(fn (AgenceCreditMouvement $m) => $this->ligne(
                $m->created_at, 'credit', ucfirst($m->type) . " #{$m->id}", $m->agence_id, $agences,
                $m->auteur?->name, null, (float) $m->montant, 'neutre',
                $m->libelle . ' · solde ' . number_format((float) $m->solde_apres, 0, ',', ' '),
            ));
    }

    private function ligne(
        $date, string $type, string $reference, $agenceId, Collection $agences,
        ?string $client, ?string $telephone, float $montant, ?string $statut, string $detail,
    ): array {
        return [
            'date' => $date,
            'type' => $type,
            'type_libelle' => self::TYPES[$type],
            'reference' => $reference,
            'agence_id' => $agenceId ? (int) $agenceId : null,
            'agence' => $agenceId ? (string) ($agences[$agenceId] ?? "Agence #{$agenceId}") : '—',
            'client' => (string) ($client ?? ''),
            'telephone' => (string) ($telephone ?? ''),
            'montant' => $montant,
            'statut' => (string) ($statut ?? ''),
            'famille' => $type === 'credit' ? 'neutre' : self::famille($statut),
            'detail' => $detail,
        ];
    }
}
