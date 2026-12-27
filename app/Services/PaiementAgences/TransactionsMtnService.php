<?php

namespace App\Services\PaiementAgences;

use App\Http\Controllers\AchatController;
use App\Models\Achat;
use App\Models\Agence;
use App\Models\Reservation;
use App\Models\Siege;
use App\Models\TransactionMtn;
use App\Models\Trajet;
use App\Models\User;
use App\Services\FraisService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Paiements MTN MoMo de l'option 3.
 *
 * Billet : le passager paie directement le compte MTN de l'agence. Une fois
 * le paiement confirmé par MTN, la vente est créée par AchatController::store,
 * inchangé — exactement comme un achat d'aujourd'hui — puis la commission
 * Tokende est déduite du crédit de l'agence.
 *
 * Recharge : l'agence paie le compte MTN de Tokende ; le montant est ajouté à
 * son crédit.
 */
class TransactionsMtnService
{
    /* =====================================================================
     | BILLETS
     * ===================================================================== */

    /**
     * Vérifie la vente, puis envoie la demande de paiement au passager.
     *
     * @param array $corps corps du tunnel, identique à POST /achats
     * @throws HttpException refus lisible par le passager
     */
    public function initierBillet(User $user, array $corps, string $telephone): TransactionMtn
    {
        [$trajet, $nombrePlaces, $reservation] = $this->verifierVente($user, $corps);

        $agence = $trajet->agence;
        $compte = $agence?->compteMtn;

        if (!$agence || !$agence->actif || !$compte || !$compte->utilisable()) {
            abort(409, 'Le paiement en ligne n’est pas encore disponible pour cette agence.');
        }

        $ventilation = FraisService::ventiler((float) $trajet->prix, $nombrePlaces);

        if (!CreditAgenceService::couvre($agence, $ventilation['commission_tokende'])) {
            Log::info('Paiement agence refusé : crédit insuffisant', ['agence_id' => $agence->id]);
            abort(409, 'Le paiement en ligne de cette agence est momentanément indisponible. Réessayez plus tard ou achetez au guichet.');
        }

        $transaction = TransactionMtn::create([
            'reference' => (string) Str::uuid(),
            'objet' => TransactionMtn::BILLET,
            'statut' => TransactionMtn::EN_ATTENTE,
            'agence_id' => $agence->id,
            'user_id' => $user->id,
            'trajet_id' => $trajet->id,
            'reservation_id' => $reservation?->id,
            'montant' => $ventilation['montant'],
            'commission' => $ventilation['commission_tokende'],
            'devise' => (string) config('tokende.paiement_agences.mtn.devise', 'XAF'),
            'telephone' => $telephone,
            'corps' => $reservation ? ['reservation_id' => $reservation->id] : $corps,
        ]);

        $message = 'Tokende — ' . $nombrePlaces . ($nombrePlaces > 1 ? ' billets ' : ' billet ')
            . $trajet->depart . ' → ' . $trajet->arrivee;

        return $this->envoyer($transaction, MtnMomoIdentifiants::pourAgence($compte), $message);
    }

    /**
     * Mêmes contrôles qu'AchatController, faits AVANT de prélever le passager :
     * on ne lui demande pas de payer une vente qui serait refusée ensuite.
     *
     * @return array{0: Trajet, 1: int, 2: ?Reservation}
     */
    private function verifierVente(User $user, array $corps): array
    {
        $reservation = null;

        if (!empty($corps['reservation_id'])) {
            $reservation = Reservation::with(['trajet.agence.compteMtn', 'sieges'])->find($corps['reservation_id']);

            if (!$reservation || (int) $reservation->user_id !== (int) $user->id) {
                abort(404, 'Réservation introuvable ou vous n’êtes pas autorisé à la payer.');
            }

            $statut = strtolower(trim((string) $reservation->statut));
            if (in_array($statut, ['annulée', 'annulee', 'expirée', 'expiree'], true)) {
                abort(409, 'Cette réservation a été annulée ou expirée et ne peut plus être achetée.');
            }
            if ($statut === 'payée' || Achat::where('reservation_id', $reservation->id)->exists()) {
                abort(409, 'Cette réservation a déjà été payée.');
            }

            $trajet = $reservation->trajet;
            $nombrePlaces = (int) $reservation->nombre_places;
        } else {
            $trajet = Trajet::with('agence.compteMtn')->find($corps['trajet_id'] ?? 0);
            $nombrePlaces = (int) ($corps['nombre_places'] ?? 0);
            $sieges = collect($corps['sieges'] ?? [])->map(fn ($s) => (int) $s)->unique()->values();

            if (!$trajet) {
                abort(404, 'Trajet introuvable.');
            }
            if ($sieges->count() !== $nombrePlaces || count($corps['voyageurs'] ?? []) !== $nombrePlaces) {
                abort(422, 'Le nombre de sièges ou de voyageurs ne correspond pas au nombre de places.');
            }
            if ((int) $trajet->places_disponibles < $nombrePlaces) {
                abort(409, 'Il ne reste pas suffisamment de places disponibles pour ce trajet.');
            }

            $libres = Siege::where('trajet_id', $trajet->id)
                ->whereIn('numero_siege', $sieges->all())
                ->where('statut', 'disponible')
                ->count();
            if ($libres !== $nombrePlaces) {
                abort(409, 'Un siège sélectionné vient d’être réservé ou acheté par un autre voyageur.');
            }
        }

        if (!$trajet) {
            abort(404, 'Le trajet associé est introuvable.');
        }

        $depart = Carbon::parse($trajet->date_depart . ' ' . $trajet->heure_depart);
        if ($depart->isPast()) {
            abort(422, 'Impossible d’acheter un billet pour un trajet déjà parti.');
        }

        return [$trajet, $nombrePlaces, $reservation];
    }

    /* =====================================================================
     | RECHARGES DE CRÉDIT
     * ===================================================================== */

    public function initierRecharge(Agence $agence, User $agent, float $montant, string $telephone): TransactionMtn
    {
        if (!MtnMomoIdentifiants::tokendeConfigure()) {
            abort(409, 'La recharge en ligne n’est pas encore configurée par Tokende.');
        }

        $transaction = TransactionMtn::create([
            'reference' => (string) Str::uuid(),
            'objet' => TransactionMtn::RECHARGE,
            'statut' => TransactionMtn::EN_ATTENTE,
            'agence_id' => $agence->id,
            'user_id' => $agent->id,
            'montant' => round($montant),
            'devise' => (string) config('tokende.paiement_agences.mtn.devise', 'XAF'),
            'telephone' => $telephone,
        ]);

        return $this->envoyer(
            $transaction,
            MtnMomoIdentifiants::tokende(),
            'Recharge crédit Tokende — ' . $agence->nom_agence,
        );
    }

    /* =====================================================================
     | COMMUN
     * ===================================================================== */

    private function envoyer(TransactionMtn $transaction, MtnMomoIdentifiants $id, string $message): TransactionMtn
    {
        $base = config('tokende.paiement_agences.mtn.callback_url');

        try {
            (new MtnMomoClient($id))->demanderPaiement(
                $transaction->reference,
                (float) $transaction->montant,
                $transaction->telephone,
                'TKD-' . $transaction->id,
                $message,
                $base ? rtrim($base, '/') . '/' . $transaction->reference : null,
            );
        } catch (MtnMomoException $e) {
            $transaction->update(['statut' => TransactionMtn::ERREUR, 'message' => $e->getMessage()]);
        }

        return $transaction->fresh();
    }

    /**
     * Interroge MTN et fait avancer la transaction. Sans effet si elle est
     * déjà terminée. Appelé par le suivi du passager, le rappel MTN et le
     * bouton « Vérifier » du back-office : un verrou évite qu'ils finalisent
     * deux fois la même vente.
     */
    public function synchroniser(TransactionMtn $transaction): TransactionMtn
    {
        if ($transaction->estTerminale()) {
            return $transaction;
        }

        return Cache::lock('transaction-mtn-' . $transaction->id, 120)->block(15, function () use ($transaction) {
            $transaction->refresh();
            if ($transaction->estTerminale()) {
                return $transaction;
            }

            if ($transaction->statut === TransactionMtn::EN_ATTENTE) {
                $this->lireStatutMtn($transaction);
            }

            if ($transaction->statut === TransactionMtn::REUSSIE) {
                $transaction->objet === TransactionMtn::RECHARGE
                    ? $this->finaliserRecharge($transaction)
                    : $this->finaliserBillet($transaction);
            }

            return $transaction->fresh();
        });
    }

    private function lireStatutMtn(TransactionMtn $transaction): void
    {
        $id = $transaction->objet === TransactionMtn::RECHARGE
            ? MtnMomoIdentifiants::tokende()
            : ($transaction->agence?->compteMtn ? MtnMomoIdentifiants::pourAgence($transaction->agence->compteMtn) : null);

        if (!$id) {
            return;
        }

        try {
            $mtn = (new MtnMomoClient($id))->statut($transaction->reference);
        } catch (MtnMomoException $e) {
            $transaction->update(['verifie_le' => now(), 'message' => $e->getMessage()]);
            return;
        }

        $maj = [
            'mtn_statut' => $mtn['status'],
            'mtn_transaction_id' => $mtn['financialTransactionId'] ?? $transaction->mtn_transaction_id,
            'verifie_le' => now(),
        ];

        if ($mtn['status'] === 'SUCCESSFUL') {
            $recu = $mtn['amount'] !== null ? (float) $mtn['amount'] : null;
            if ($recu !== null && abs($recu - (float) $transaction->montant) > 1.0) {
                Log::warning('MTN MoMo : montant incohérent', ['transaction' => $transaction->id]);
                $maj += ['statut' => TransactionMtn::A_REMBOURSER, 'message' => 'Montant reçu différent du montant demandé.'];
            } else {
                $maj['statut'] = TransactionMtn::REUSSIE;
            }
        } elseif ($mtn['status'] === 'FAILED') {
            $maj += ['statut' => TransactionMtn::ECHOUEE, 'message' => $this->raison($mtn['reason'])];
        }

        $transaction->update($maj);
    }

    /**
     * Crée la vente avec le contrôleur d'achat existant, au nom du passager.
     * Si elle échoue (siège pris entre-temps…), l'argent est déjà sur le
     * compte de l'agence : la transaction passe « à rembourser ».
     */
    private function finaliserBillet(TransactionMtn $transaction): void
    {
        $user = $transaction->user;
        if (!$user) {
            $transaction->update(['statut' => TransactionMtn::A_REMBOURSER, 'message' => 'Compte du passager introuvable.']);
            return;
        }

        $requete = Request::create('/api/achats', 'POST', $transaction->corps ?? []);
        $requete->headers->set('Accept', 'application/json');
        $requete->setUserResolver(fn () => $user);

        $garde = Auth::guard();
        $avant = $garde->user();
        $garde->setUser($user);

        try {
            $reponse = app(AchatController::class)->store($requete);
        } catch (\Throwable $e) {
            Log::error('Paiement agence : finalisation impossible', ['transaction' => $transaction->id, 'erreur' => $e->getMessage()]);
            $reponse = null;
        } finally {
            $avant ? $garde->setUser($avant) : $garde->forgetUser();
        }

        $donnees = $reponse ? $reponse->getData(true) : [];
        $achatId = $reponse && $reponse->getStatusCode() === 201 ? ($donnees['data']['id'] ?? null) : null;

        if (!$achatId) {
            $transaction->update([
                'statut' => TransactionMtn::A_REMBOURSER,
                'message' => mb_substr((string) ($donnees['message'] ?? 'La vente n’a pas pu être créée.'), 0, 255),
            ]);
            return;
        }

        $achat = Achat::find($achatId);
        $transaction->update([
            'statut' => TransactionMtn::FINALISEE,
            'achat_id' => $achatId,
            'reservation_id' => $achat?->reservation_id ?? $transaction->reservation_id,
            'finalise_le' => now(),
            'message' => null,
        ]);

        if ($achat && $transaction->agence) {
            CreditAgenceService::debiterCommission($achat, $transaction->agence);
        }
    }

    private function finaliserRecharge(TransactionMtn $transaction): void
    {
        DB::transaction(function () use ($transaction) {
            CreditAgenceService::crediterRecharge($transaction);
            $transaction->update(['statut' => TransactionMtn::FINALISEE, 'finalise_le' => now(), 'message' => null]);
        });
    }

    private function raison(?string $code): string
    {
        return match (strtoupper((string) $code)) {
            'APPROVAL_REJECTED', 'REJECTED' => 'Paiement refusé sur le téléphone.',
            'EXPIRED' => 'Délai de confirmation dépassé.',
            'NOT_ENOUGH_FUNDS' => 'Solde Mobile Money insuffisant.',
            'PAYER_NOT_FOUND' => 'Numéro MTN Mobile Money introuvable.',
            default => 'Paiement non abouti.',
        };
    }
}
