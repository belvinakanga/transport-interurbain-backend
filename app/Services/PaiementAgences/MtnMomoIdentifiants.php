<?php

namespace App\Services\PaiementAgences;

use App\Models\AgenceCompteMtn;

/**
 * Identifiants d'un compte Collections MTN MoMo : celui d'une agence (billets)
 * ou celui de Tokende (recharges de crédit).
 */
final class MtnMomoIdentifiants
{
    public function __construct(
        public readonly string $subscriptionKey,
        public readonly string $apiUser,
        public readonly string $apiKey,
        public readonly string $baseUrl,
        public readonly string $environnement,
        public readonly string $devise,
    ) {
    }

    public static function pourAgence(AgenceCompteMtn $compte): self
    {
        return self::avec(
            (string) $compte->subscription_key,
            (string) $compte->api_user,
            (string) $compte->api_key,
        );
    }

    /** Compte de Tokende, qui reçoit les recharges de crédit des agences. */
    public static function tokende(): self
    {
        $c = config('tokende.paiement_agences.mtn.tokende', []);

        return self::avec(
            (string) ($c['subscription_key'] ?? ''),
            (string) ($c['api_user'] ?? ''),
            (string) ($c['api_key'] ?? ''),
        );
    }

    public static function tokendeConfigure(): bool
    {
        $c = config('tokende.paiement_agences.mtn.tokende', []);

        return !empty($c['subscription_key']) && !empty($c['api_user']) && !empty($c['api_key']);
    }

    private static function avec(string $subscriptionKey, string $apiUser, string $apiKey): self
    {
        $mtn = config('tokende.paiement_agences.mtn', []);

        return new self(
            $subscriptionKey,
            $apiUser,
            $apiKey,
            rtrim((string) ($mtn['base_url'] ?? ''), '/'),
            (string) ($mtn['environnement'] ?? 'sandbox'),
            (string) ($mtn['devise'] ?? 'XAF'),
        );
    }
}
