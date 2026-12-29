<?php

namespace App\Services\PaiementAgences;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client du produit « Collections » de l'API MTN MoMo.
 *
 *   POST /collection/token/                    jeton d'accès (Basic api_user:api_key)
 *   POST /collection/v1_0/requesttopay         demande de paiement (202)
 *   GET  /collection/v1_0/requesttopay/{ref}   statut : PENDING | SUCCESSFUL | FAILED
 *
 * Un client = un compte = un porte-monnaie. Aucune clé n'est jamais écrite
 * dans un journal.
 */
class MtnMomoClient
{
    public function __construct(private readonly MtnMomoIdentifiants $id)
    {
    }

    /** Jeton d'accès, mis en cache jusqu'à une minute avant son expiration. */
    public function jeton(): string
    {
        $cle = 'mtn-momo-jeton-' . sha1($this->id->baseUrl . '|' . $this->id->apiUser . '|' . $this->id->apiKey);

        if ($jeton = Cache::get($cle)) {
            return $jeton;
        }

        $reponse = $this->appel(fn () => Http::withBasicAuth($this->id->apiUser, $this->id->apiKey)
            ->withHeaders(['Ocp-Apim-Subscription-Key' => $this->id->subscriptionKey])
            ->acceptJson()
            ->timeout(20)
            ->post($this->id->baseUrl . '/collection/token/'));

        $jeton = (string) $reponse->json('access_token', '');
        if ($jeton === '') {
            throw new MtnMomoException('Réponse MTN sans jeton d\'accès.');
        }

        $duree = max(60, (int) $reponse->json('expires_in', 3600) - 60);
        Cache::put($cle, $jeton, $duree);

        return $jeton;
    }

    /**
     * Envoie la demande de paiement au téléphone du payeur.
     *
     * @param string $reference UUID v4, identifiant de la demande chez MTN
     */
    public function demanderPaiement(
        string $reference,
        float $montant,
        string $telephone,
        string $externalId,
        string $message,
        ?string $callbackUrl = null,
    ): void {
        $entetes = $this->entetes() + ['X-Reference-Id' => $reference];
        if ($callbackUrl) {
            $entetes['X-Callback-Url'] = $callbackUrl;
        }

        $this->appel(fn () => Http::withHeaders($entetes)
            ->acceptJson()
            ->timeout(30)
            ->post($this->id->baseUrl . '/collection/v1_0/requesttopay', [
                'amount' => (string) (int) round($montant),
                'currency' => $this->id->devise,
                'externalId' => $externalId,
                'payer' => [
                    'partyIdType' => 'MSISDN',
                    'partyId' => $telephone,
                ],
                'payerMessage' => mb_substr($message, 0, 160),
                'payeeNote' => mb_substr($message, 0, 160),
            ]));
    }

    /**
     * @return array{status: string, reason: ?string, financialTransactionId: ?string, amount: ?string}
     */
    public function statut(string $reference): array
    {
        $reponse = $this->appel(fn () => Http::withHeaders($this->entetes())
            ->acceptJson()
            ->timeout(20)
            ->get($this->id->baseUrl . '/collection/v1_0/requesttopay/' . urlencode($reference)));

        $raison = $reponse->json('reason');

        return [
            'status' => strtoupper((string) $reponse->json('status', '')),
            'reason' => is_array($raison) ? ($raison['code'] ?? json_encode($raison)) : $raison,
            'financialTransactionId' => $reponse->json('financialTransactionId'),
            'amount' => $reponse->json('amount'),
        ];
    }

    private function entetes(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->jeton(),
            'X-Target-Environment' => $this->id->environnement,
            'Ocp-Apim-Subscription-Key' => $this->id->subscriptionKey,
        ];
    }

    private function appel(callable $requete): Response
    {
        try {
            /** @var Response $reponse */
            $reponse = $requete();
        } catch (ConnectionException) {
            throw new MtnMomoException('MTN MoMo injoignable.');
        }

        if ($reponse->successful()) {
            return $reponse;
        }

        $detail = $reponse->json('message') ?? $reponse->json('code') ?? $reponse->reason();
        Log::warning('MTN MoMo : appel refusé', [
            'http' => $reponse->status(),
            'detail' => is_string($detail) ? $detail : json_encode($detail),
        ]);

        throw new MtnMomoException(match ($reponse->status()) {
            401 => 'Identifiants MTN refusés.',
            404 => 'Transaction inconnue chez MTN.',
            409 => 'Référence de transaction déjà utilisée.',
            default => 'MTN MoMo a refusé la demande (HTTP ' . $reponse->status() . ').',
        });
    }
}
