<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TransactionMtn;
use App\Services\PaiementAgences\TransactionsMtnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Paiement des billets directement sur le compte MTN MoMo de l'agence
 * (option 3). Voir docs/paiement-agences.md.
 */
class PaiementAgenceController extends Controller
{
    public function __construct(private readonly TransactionsMtnService $service)
    {
    }

    /**
     * GET /paiements-agence/configuration — public, toujours déclarée.
     *
     * Les applications web et mobile la lisent pour choisir le parcours de
     * paiement : activer l'option 3 ne demande donc aucune mise à jour des
     * applications, seulement le drapeau du backend.
     */
    public function configuration(): JsonResponse
    {
        $actif = (bool) config('tokende.paiement_agences.actif');

        return response()->json([
            'actif' => $actif,
            'operateurs' => $actif ? ['MTN'] : [],
            'devise' => (string) config('tokende.paiement_agences.mtn.devise', 'XAF'),
        ]);
    }

    /** POST /paiements-agence — corps du tunnel (comme POST /achats) + telephone. */
    public function initier(Request $request): JsonResponse
    {
        $valide = $request->validate([
            'telephone' => ['required', 'string', 'regex:/^242\d{9}$/'],

            'reservation_id' => ['nullable', 'integer', 'exists:reservations,id'],
            'trajet_id' => ['required_without:reservation_id', 'integer', 'exists:trajets,id'],
            'nombre_places' => ['required_without:reservation_id', 'integer', 'min:1'],
            'sieges' => ['required_without:reservation_id', 'array', 'min:1'],
            'sieges.*' => ['required', 'integer', 'distinct', 'min:1'],
            'voyageurs' => ['required_without:reservation_id', 'array', 'min:1'],
            'voyageurs.*.prenom' => ['required', 'string', 'max:100'],
            'voyageurs.*.nom' => ['required', 'string', 'max:100'],
            'voyageurs.*.email' => ['nullable', 'email', 'max:255'],
            'voyageurs.*.telephone' => ['nullable', 'string', 'max:30'],
            'voyageurs.*.siege' => ['required', 'integer', 'min:1'],
        ], [
            'telephone.regex' => 'Numéro invalide. Utilisez le format 242XXXXXXXXX.',
        ]);

        $telephone = $valide['telephone'];
        unset($valide['telephone']);

        $transaction = $this->service->initierBillet($request->user(), $valide, $telephone);

        if ($transaction->statut === TransactionMtn::ERREUR) {
            return response()->json([
                'message' => 'La demande de paiement n’a pas pu être envoyée. Réessayez dans un instant.',
                'transaction' => self::presenter($transaction),
            ], 502);
        }

        return response()->json([
            'message' => 'Validez le paiement sur votre téléphone.',
            'transaction' => self::presenter($transaction),
        ], 202);
    }

    /** GET /paiements-agence/{reference} — suivi par le passager. */
    public function statut(Request $request, string $reference): JsonResponse
    {
        $transaction = TransactionMtn::where('reference', $reference)
            ->where('objet', TransactionMtn::BILLET)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $transaction = $this->service->synchroniser($transaction);

        return response()->json(['transaction' => self::presenter($transaction)]);
    }

    public static function presenter(TransactionMtn $t): array
    {
        $t->loadMissing('achat');

        return [
            'reference' => $t->reference,
            'statut' => $t->statut,
            'libelle' => $t->libelleStatut(),
            'message' => $t->message,
            'montant' => $t->montant,
            'devise' => $t->devise,
            'telephone' => $t->telephone,
            'achat' => $t->achat ? [
                'id' => $t->achat->id,
                'reference' => $t->achat->reference,
                'reservation_id' => $t->achat->reservation_id,
            ] : null,
            'cree_le' => $t->created_at?->toIso8601String(),
        ];
    }
}
