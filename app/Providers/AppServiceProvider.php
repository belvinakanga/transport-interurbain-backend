<?php

namespace App\Providers;

use App\Observers\JournalObserver;
use App\Services\Journal;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->journalDActivite();
    }

    /**
     * Journal d'activité de la supervision admin (docs/supervision.md).
     * Observateurs passifs : ils n'interviennent dans aucune opération.
     */
    private function journalDActivite(): void
    {
        foreach (array_keys(JournalObserver::SUIVIS) as $modele) {
            $modele::observe(JournalObserver::class);
        }

        // Back-office (session web).
        Event::listen(Login::class, fn (Login $e) => Journal::ecrire(
            'session.connexion', 'Connexion au back-office', 'session', null, $e->user->agence_id ?? null, null, $e->user->id,
        ));
        Event::listen(Logout::class, fn (Logout $e) => $e->user ? Journal::ecrire(
            'session.deconnexion', 'Déconnexion du back-office', 'session', null, $e->user->agence_id ?? null, null, $e->user->id,
        ) : null);
        Event::listen(Failed::class, fn (Failed $e) => Journal::ecrire(
            'session.echec', 'Échec de connexion pour ' . mb_substr((string) ($e->credentials['email'] ?? '?'), 0, 120),
            'session', null, $e->user?->agence_id, null, $e->user?->id,
        ));

        // Applications web et mobile : une connexion crée un jeton Sanctum.
        PersonalAccessToken::created(fn (PersonalAccessToken $t) => Journal::ecrire(
            'session.connexion_app', 'Connexion à l’application', 'session', null,
            $t->tokenable?->agence_id ?? null, null, (int) $t->tokenable_id,
        ));
    }
}
