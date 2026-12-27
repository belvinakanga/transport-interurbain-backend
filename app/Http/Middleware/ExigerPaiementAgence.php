<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Option 3 active : un billet ne peut plus être validé sans paiement.
 *
 * Posé sur POST /achats et POST /reservations/{id}/payer. Sans effet tant
 * que TOKENDE_PAIEMENT_AGENCES_ACTIF est faux. Le paiement agence crée la
 * vente en appelant directement AchatController : il ne passe pas par ici.
 */
class ExigerPaiementAgence
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('tokende.paiement_agences.actif')) {
            return response()->json([
                'message' => 'Le paiement se fait désormais par MTN Mobile Money. Mettez à jour l’application.',
                'code' => 'paiement_agence_requis',
            ], 409);
        }

        return $next($request);
    }
}
