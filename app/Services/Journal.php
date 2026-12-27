<?php

namespace App\Services;

use App\Models\JournalActivite;
use Illuminate\Support\Facades\Log;

/**
 * Écriture dans le journal d'activité.
 *
 * Ne lève jamais d'exception : un journal qui échoue ne doit pas faire
 * échouer une vente, une réservation ou une connexion.
 */
class Journal
{
    /** Désactivé pendant les écritures internes au journal (évite toute boucle). */
    private static bool $suspendu = false;

    public static function ecrire(
        string $action,
        string $description,
        ?string $sujetType = null,
        ?int $sujetId = null,
        ?int $agenceId = null,
        ?array $changements = null,
        ?int $userId = null,
    ): void {
        if (self::$suspendu) {
            return;
        }

        self::$suspendu = true;

        try {
            $user = $userId ? null : auth()->user();

            JournalActivite::create([
                'user_id' => $userId ?? $user?->id,
                'role' => $user?->role ?? ($userId ? \App\Models\User::whereKey($userId)->value('role') : null),
                'agence_id' => $agenceId,
                'action' => $action,
                'sujet_type' => $sujetType,
                'sujet_id' => $sujetId,
                'description' => mb_substr($description, 0, 255),
                'changements' => $changements ?: null,
                'ip' => app()->runningInConsole() ? null : request()?->ip(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Journal d’activité non écrit', ['action' => $action, 'erreur' => $e->getMessage()]);
        } finally {
            self::$suspendu = false;
        }
    }
}
