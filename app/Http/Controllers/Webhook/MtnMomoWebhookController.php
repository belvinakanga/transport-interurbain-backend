<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\TransactionMtn;
use App\Services\PaiementAgences\TransactionsMtnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/**
 * Rappel MTN MoMo (PUT ou POST /webhooks/mtn-momo/{reference}).
 *
 * Le contenu du rappel n'est pas signé : il n'est jamais cru. Il sert
 * seulement de signal pour relire le statut auprès de MTN, avec les
 * identifiants du compte concerné.
 */
class MtnMomoWebhookController extends Controller
{
    public function handle(string $reference, TransactionsMtnService $service): JsonResponse
    {
        $transaction = TransactionMtn::where('reference', $reference)->first();

        if ($transaction) {
            try {
                $service->synchroniser($transaction);
            } catch (\Throwable $e) {
                Log::warning('Rappel MTN MoMo non traité', ['transaction' => $transaction->id, 'erreur' => $e->getMessage()]);
            }
        }

        return response()->json(['success' => true]);
    }
}
