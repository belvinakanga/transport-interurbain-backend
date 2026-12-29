<?php

namespace App\Observers;

use App\Models\Abonnement;
use App\Models\Achat;
use App\Models\Agence;
use App\Models\AgenceCompteMtn;
use App\Models\AgenceCreditMouvement;
use App\Models\Billet;
use App\Models\Paiement;
use App\Models\PaiementAgence;
use App\Models\Reservation;
use App\Models\TransactionMtn;
use App\Models\Trajet;
use App\Models\User;
use App\Services\Journal;
use Illuminate\Database\Eloquent\Model;

/**
 * Alimente le journal d'activité à partir des événements Eloquent.
 *
 * Purement passif : il lit le modèle après coup et n'en modifie rien.
 * Enregistré dans AppServiceProvider pour les modèles de SUIVIS.
 */
class JournalObserver
{
    /** Modèles suivis => type de sujet. */
    public const SUIVIS = [
        Agence::class => 'agence',
        Trajet::class => 'trajet',
        Reservation::class => 'reservation',
        Achat::class => 'achat',
        Billet::class => 'billet',
        Paiement::class => 'paiement',
        User::class => 'utilisateur',
        Abonnement::class => 'abonnement',
        PaiementAgence::class => 'reglement',
        AgenceCompteMtn::class => 'compte_mtn',
        AgenceCreditMouvement::class => 'credit',
        TransactionMtn::class => 'transaction_mtn',
    ];

    /** Jamais écrits dans le journal, même masqués. */
    private const SECRETS = [
        'password', 'remember_token', 'api_key', 'api_user', 'subscription_key',
        'corps', 'raw_response', 'qr_code', 'two_factor_secret', 'two_factor_recovery_codes',
    ];

    /** Champs dont la modification seule ne mérite pas une ligne (bruit). */
    private const IGNORES = [
        'updated_at', 'created_at', 'places_disponibles', 'credit_solde',
        'status_checked_at', 'verifie_le', 'email_verified_at',
    ];

    /** Seules ces modifications de transaction MTN / paiement sont journalisées. */
    private const SUIVIS_STATUT = ['statut'];

    public function created(Model $m): void
    {
        $this->sansRisque(fn () => $this->createdInterne($m));
    }

    private function createdInterne(Model $m): void
    {
        $type = $this->type($m);
        Journal::ecrire($type . '.cree', $this->decrire($m, 'créé'), $type, $m->getKey(), $this->agence($m));
    }

    public function updated(Model $m): void
    {
        $this->sansRisque(fn () => $this->updatedInterne($m));
    }

    private function updatedInterne(Model $m): void
    {
        $changes = array_diff_key($m->getChanges(), array_flip(self::IGNORES));

        if (in_array($this->type($m), ['transaction_mtn', 'paiement'], true)) {
            $changes = array_intersect_key($changes, array_flip(self::SUIVIS_STATUT));
        }

        if ($changes === []) {
            return;
        }

        $detail = [];
        foreach ($changes as $champ => $apres) {
            $detail[$champ] = in_array($champ, self::SECRETS, true)
                ? 'modifié'
                : [$this->court($m->getOriginal($champ)), $this->court($apres)];
        }

        $type = $this->type($m);
        $action = $type . '.modifie';
        if (array_key_exists('statut', $changes)) {
            $action = $type . '.statut';
        } elseif ($type === 'agence' && array_key_exists('actif', $changes)) {
            $action = $m->actif ? 'agence.reactivee' : 'agence.suspendue';
        }

        Journal::ecrire($action, $this->decrire($m, 'modifié'), $type, $m->getKey(), $this->agence($m), $detail);
    }

    public function deleted(Model $m): void
    {
        $this->sansRisque(fn () => $this->deletedInterne($m));
    }

    private function deletedInterne(Model $m): void
    {
        $type = $this->type($m);
        Journal::ecrire($type . '.supprime', $this->decrire($m, 'supprimé'), $type, $m->getKey(), $this->agence($m));
    }

    /** Un journal ne doit jamais faire échouer l'opération observée. */
    private function sansRisque(callable $f): void
    {
        try {
            $f();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('JournalObserver', ['erreur' => $e->getMessage()]);
        }
    }

    private function type(Model $m): string
    {
        return self::SUIVIS[$m::class] ?? strtolower(class_basename($m));
    }

    private function court(mixed $v): mixed
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d H:i');
        }

        return is_string($v) ? mb_substr($v, 0, 80) : (is_scalar($v) || $v === null ? $v : json_encode($v));
    }

    /** Phrase lisible par un administrateur. */
    private function decrire(Model $m, string $verbe): string
    {
        $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' FCFA';

        return match (true) {
            $m instanceof Agence => "Agence {$verbe}e : {$m->nom_agence}",
            $m instanceof Trajet => "Trajet {$verbe} : {$m->depart} → {$m->arrivee}, {$m->date_depart} {$m->heure_depart}",
            $m instanceof Reservation => "Réservation {$verbe}e #{$m->id} ({$m->nombre_places} place(s), {$m->statut})",
            $m instanceof Achat => "Achat {$verbe} " . ($m->reference ?? "#{$m->id}") . ' — ' . $fcfa($m->montant) . " ({$m->statut})",
            $m instanceof Billet => "Billet {$verbe} #{$m->id}",
            $m instanceof Paiement => "Paiement {$verbe} #{$m->id} — " . $fcfa($m->montant) . " ({$m->statut})",
            $m instanceof User => "Utilisateur {$verbe} : {$m->name} ({$m->role})",
            $m instanceof Abonnement => "Abonnement {$verbe} #{$m->id}",
            $m instanceof PaiementAgence => "Règlement agence {$verbe} #{$m->id} — " . $fcfa($m->montant ?? 0) . ' (' . ($m->statut ?? '') . ')',
            $m instanceof AgenceCompteMtn => "Compte MTN de l'agence {$verbe}",
            $m instanceof AgenceCreditMouvement => ucfirst($m->type) . ' de crédit : ' . ($m->montant > 0 ? '+' : '') . $fcfa($m->montant) . " — {$m->libelle}",
            $m instanceof TransactionMtn => 'Transaction MTN (' . $m->objet . ') ' . $fcfa($m->montant) . ' : ' . $m->libelleStatut(),
            default => class_basename($m) . " {$verbe}",
        };
    }

    /** Agence concernée, pour filtrer le journal par agence. */
    private function agence(Model $m): ?int
    {
        try {
            return match (true) {
                $m instanceof Agence => $m->id,
                $m instanceof Trajet, $m instanceof User, $m instanceof Abonnement, $m instanceof PaiementAgence,
                $m instanceof AgenceCompteMtn, $m instanceof AgenceCreditMouvement, $m instanceof TransactionMtn
                    => $m->agence_id ? (int) $m->agence_id : null,
                $m instanceof Achat => $this->agenceDuTrajet($m->trajet_id) ?? $this->agenceDeReservation($m->reservation_id),
                $m instanceof Reservation => $this->agenceDuTrajet($m->trajet_id),
                $m instanceof Billet, $m instanceof Paiement => $this->agenceDeReservation($m->reservation_id),
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }
    }

    private function agenceDuTrajet($trajetId): ?int
    {
        return $trajetId ? (Trajet::whereKey($trajetId)->value('agence_id') ?: null) : null;
    }

    private function agenceDeReservation($reservationId): ?int
    {
        return $reservationId ? $this->agenceDuTrajet(Reservation::whereKey($reservationId)->value('trajet_id')) : null;
    }
}
