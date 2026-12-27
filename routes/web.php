<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\VoyageController;
use App\Http\Controllers\ReservationClientController;
use App\Http\Controllers\AgenceController;
use App\Http\Controllers\TrajetController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\PaiementController;
use App\Http\Controllers\BilletController;
use App\Http\Controllers\AvisController;
use App\Http\Controllers\AchatController;
use App\Http\Controllers\VoyageurController;
use App\Http\Controllers\RapportController;
use App\Http\Controllers\AbonnementController;
use App\Http\Controllers\SiegeController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\PaiementAgenceController;
use App\Http\Controllers\AdminSupportController;


/*
|--------------------------------------------------------------------------
| PAGE D'ACCUEIL
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('welcome');
});


/*
|--------------------------------------------------------------------------
| DASHBOARD
|--------------------------------------------------------------------------
*/

Route::get('/dashboard', function () {
    return redirect('/admin');
})
    ->middleware(['auth', 'verified'])
    ->name('dashboard');


/*
|--------------------------------------------------------------------------
| ROUTES PROTÉGÉES
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| AGENCE SUSPENDUE
|--------------------------------------------------------------------------
|
| Page d'information affichée aux agents dont l'agence est désactivée.
| Elle reste accessible pendant la suspension, sinon l'agent n'aurait
| aucun moyen de comprendre ni de se déconnecter.
|
*/

Route::get('/agence-suspendue', function () {
    $user = auth()->user();

    // Un agent dont l'agence est de nouveau active n'a rien à faire ici.
    if ($user?->role !== 'agent' || $user->agence?->actif !== false) {
        return redirect('/admin');
    }

    return view('agence-suspendue');
})
    ->middleware('auth')
    ->name('agence.suspendue');


Route::middleware(['auth', 'agence.active'])->group(function () {
    /*
    |--------------------------------------------------------------------------
    | NOTIFICATIONS DU BACK-OFFICE
    |--------------------------------------------------------------------------
    |
    | Mêmes notifications que côté mobile : un message de voyageur prévient
    | l'équipe ici, et le voyageur dans son application.
    |
    */

    Route::get(
        '/notifications',
        [\App\Http\Controllers\NotificationWebController::class, 'index']
    )->name('notifications.index');

    Route::get(
        '/notifications/{id}/ouvrir',
        [\App\Http\Controllers\NotificationWebController::class, 'ouvrir']
    )->name('notifications.ouvrir');

    Route::post(
        '/notifications/tout-lu',
        [\App\Http\Controllers\NotificationWebController::class, 'toutMarquerLu']
    )->name('notifications.tout-lu');


    /*
|--------------------------------------------------------------------------
| ESPACE AGENT
|--------------------------------------------------------------------------
*/

Route::get(
    '/agent/dashboard',
    [AgentController::class, 'dashboard']
)->name('agent.dashboard');

Route::get(
    '/agent/paiements',
    [AgentController::class, 'paiements']
)->name('agent.paiements');

    /*
    |--------------------------------------------------------------------------
    | PROFIL
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/profile',
        [ProfileController::class, 'edit']
    )->name('profile.edit');

    Route::patch(
        '/profile',
        [ProfileController::class, 'update']
    )->name('profile.update');

    Route::delete(
        '/profile',
        [ProfileController::class, 'destroy']
    )->name('profile.destroy');


    /*
    |--------------------------------------------------------------------------
    | ADMINISTRATION - DASHBOARD
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/admin',
        [AdminController::class, 'index']
    );


    /*
|--------------------------------------------------------------------------
| ADMIN - SUPPORT
|--------------------------------------------------------------------------
*/

Route::get(
    '/admin/support',
    [AdminSupportController::class, 'index']
)->name('admin.support.index');

Route::get(
    '/admin/support/{id}',
    [AdminSupportController::class, 'show']
)->name('admin.support.show');

Route::post(
    '/admin/support/{id}/reply',
    [AdminSupportController::class, 'reply']
)->name('admin.support.reply');

Route::post(
    '/admin/support/{id}/close',
    [AdminSupportController::class, 'close']
)->name('admin.support.close');


Route::post(
    '/admin/support/{id}/reopen',
    [AdminSupportController::class, 'reopen']
)->name('admin.support.reopen');


    /*
    |--------------------------------------------------------------------------
    | ADMIN - AGENCES
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/admin/agences',
        [AdminController::class, 'agences']
    );

    Route::get(
        '/admin/agences/create',
        [AdminController::class, 'createAgence']
    );

    Route::post(
        '/admin/agences/store',
        [AdminController::class, 'storeAgence']
    );

    Route::get(
        '/admin/agences/{id}/edit',
        [AdminController::class, 'editAgence']
    );

    Route::put(
        '/admin/agences/{id}',
        [AdminController::class, 'updateAgence']
    );

    Route::get(
        '/admin/agences/{id}',
        [AdminController::class, 'showAgence']
    );

    Route::delete(
        '/admin/agences/{id}',
        [AdminController::class, 'destroyAgence']
    );

    /*
    |--------------------------------------------------------------------------
    | ADMIN - ACTIVATION DES AGENCES
    |--------------------------------------------------------------------------
    |
    | Suspendre une agence la retire de la vente sans toucher à son
    | historique. Réservé à l'administrateur.
    |
    */

    Route::patch(
        '/admin/agences/{id}/desactiver',
        [AdminController::class, 'desactiverAgence']
    )->name('admin.agences.desactiver');

    Route::patch(
        '/admin/agences/{id}/activer',
        [AdminController::class, 'activerAgence']
    )->name('admin.agences.activer');


    /*
    |--------------------------------------------------------------------------
    | ADMIN - TRAJETS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/admin/trajets',
        [AdminController::class, 'trajets']
    )->name('admin.trajets');

    Route::get(
        '/admin/trajets/create',
        [AdminController::class, 'createTrajet']
    );

    Route::post(
        '/admin/trajets/store',
        [AdminController::class, 'storeTrajet']
    );

    Route::get(
        '/admin/trajets/{id}/edit',
        [AdminController::class, 'editTrajet']
    );

    Route::put(
        '/admin/trajets/{id}',
        [AdminController::class, 'updateTrajet']
    );

    Route::get(
        '/admin/trajets/{id}',
        [AdminController::class, 'showTrajet']
    );

    Route::delete(
        '/admin/trajets/{id}',
        [AdminController::class, 'destroyTrajet']
    );


    /*
    |--------------------------------------------------------------------------
    | ADMIN - RÉSERVATIONS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/admin/reservations',
        [AdminController::class, 'reservations']
    )->name('admin.reservations');


    /*
    |--------------------------------------------------------------------------
    | ADMIN - PAIEMENTS VOYAGEURS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/admin/paiements',
        [AdminController::class, 'paiements']
    );

    Route::get(
    '/admin/commissions',
    [AdminController::class, 'commissions']
)->name('admin.commissions');


    /*
|--------------------------------------------------------------------------
| ADMIN - BILLETS
|--------------------------------------------------------------------------
*/

Route::get(
    '/admin/billets',
    [AdminController::class, 'billets']
);

Route::post(
    '/admin/billets/verifier',
    [AdminController::class, 'verifierBillet']
)->name('admin.billets.verifier');

Route::get(
    '/admin/billets/{id}',
    [BilletController::class, 'show']
);

Route::delete(
    '/admin/billets/{id}',
    [BilletController::class, 'destroy']
);


    /*
    |--------------------------------------------------------------------------
    | ADMIN - AVIS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/admin/avis',
        [AdminController::class, 'avis']
    );

    Route::get(
        '/admin/avis/{id}',
        [AvisController::class, 'show']
    );

    Route::delete(
        '/admin/avis/{id}',
        [AvisController::class, 'destroy']
    );


    /*
|--------------------------------------------------------------------------
| ADMIN - VOYAGEURS
|--------------------------------------------------------------------------
*/

Route::get(
    '/admin/voyageurs',
    [VoyageurController::class, 'index']
)->name('voyageurs.index');

Route::get(
    '/admin/voyageurs/create',
    [VoyageurController::class, 'create']
)->name('voyageurs.create');

Route::post(
    '/admin/voyageurs',
    [VoyageurController::class, 'store']
)->name('voyageurs.store');

/*
|--------------------------------------------------------------------------
| MODIFIER UN UTILISATEUR
|--------------------------------------------------------------------------
*/

Route::get(
    '/admin/voyageurs/{id}/edit',
    [VoyageurController::class, 'edit']
)
    ->whereNumber('id')
    ->name('voyageurs.edit');

Route::put(
    '/admin/voyageurs/{id}',
    [VoyageurController::class, 'update']
)
    ->whereNumber('id')
    ->name('voyageurs.update');

/*
|--------------------------------------------------------------------------
| VOIR UN UTILISATEUR
|--------------------------------------------------------------------------
*/

Route::get(
    '/admin/voyageurs/{id}',
    [VoyageurController::class, 'show']
)
    ->whereNumber('id')
    ->name('voyageurs.show');

/*
|--------------------------------------------------------------------------
| SUPPRIMER UN UTILISATEUR
|--------------------------------------------------------------------------
*/

Route::delete(
    '/admin/voyageurs/{id}',
    [VoyageurController::class, 'destroy']
)
    ->whereNumber('id')
    ->name('voyageurs.destroy');

    /*
    |--------------------------------------------------------------------------
    | ADMIN - ABONNEMENTS
    |--------------------------------------------------------------------------
    |
    | IMPORTANT :
    | /create doit être placé avant /{id}
    |
    */

    Route::get(
        '/admin/abonnements',
        [AbonnementController::class, 'index']
    )->name('admin.abonnements');

    Route::get(
        '/admin/abonnements/create',
        [AbonnementController::class, 'create']
    )->name('admin.abonnements.create');

    Route::post(
        '/admin/abonnements',
        [AbonnementController::class, 'store']
    )->name('admin.abonnements.store');

    Route::get(
        '/admin/abonnements/{id}',
        [AbonnementController::class, 'show']
    )
        ->whereNumber('id')
        ->name('admin.abonnements.show');

    Route::delete(
        '/admin/abonnements/{id}',
        [AbonnementController::class, 'destroy']
    )
        ->whereNumber('id')
        ->name('admin.abonnements.destroy');

    Route::get(
    '/admin/abonnements/{id}/edit',
    [AbonnementController::class, 'edit']
)
    ->whereNumber('id')
    ->name('admin.abonnements.edit');

Route::put(
    '/admin/abonnements/{id}',
    [AbonnementController::class, 'update']
)
    ->whereNumber('id')
    ->name('admin.abonnements.update');    


    /*
    |--------------------------------------------------------------------------
    | ADMIN / AGENT - PAIEMENTS DES AGENCES
    |--------------------------------------------------------------------------
    |
    | L'Admin crée l'échéance.
    | L'Agent consulte et paie son échéance.
    |
    */

    Route::get(
        '/paiements-agences',
        [PaiementAgenceController::class, 'index']
    )->name('paiements-agences.index');

    /*
     * Ancienne page de création manuelle.
     * On la conserve pour l'instant afin de ne rien casser,
     * mais avec notre nouveau fonctionnement l'Abonnement
     * crée automatiquement l'échéance.
     */
    Route::get(
        '/paiements-agences/create',
        [PaiementAgenceController::class, 'create']
    )->name('paiements-agences.create');

    Route::post(
        '/paiements-agences',
        [PaiementAgenceController::class, 'store']
    )->name('paiements-agences.store');

    /*
     * Page de confirmation de paiement côté Agent.
     */
    Route::get(
        '/paiements-agences/{id}/pay',
        [PaiementAgenceController::class, 'paymentForm']
    )
        ->whereNumber('id')
        ->name('paiements-agences.pay.form');

    /*
     * Effectuer le paiement côté Agent.
     */
    Route::post(
        '/paiements-agences/{id}/pay',
        [PaiementAgenceController::class, 'pay']
    )
        ->whereNumber('id')
        ->name('paiements-agences.pay');

    /*
     * Validation manuelle côté Admin.
     */
    Route::patch(
        '/paiements-agences/{id}/paid',
        [PaiementAgenceController::class, 'markAsPaid']
    )
        ->whereNumber('id')
        ->name('paiements-agences.paid');


    /*
    |--------------------------------------------------------------------------
    | ESPACE VOYAGEUR
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/voyages',
        [VoyageController::class, 'index']
    );

    Route::get(
        '/reservation/create/{id}',
        [ReservationClientController::class, 'create']
    );

    Route::post(
        '/reservation/store',
        [ReservationClientController::class, 'store']
    );

    Route::put(
        '/reservations/{id}/annuler',
        [ReservationController::class, 'annuler']
    );


    /*
    |--------------------------------------------------------------------------
    | PAIEMENT CLIENT
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/paiement/create/{reservation}',
        [PaiementController::class, 'create']
    );

    Route::post(
        '/paiement/store',
        [PaiementController::class, 'store']
    );


    /*
    |--------------------------------------------------------------------------
    | MES BILLETS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/mes-billets',
        [BilletController::class, 'mesBillets']
    );


    /*
    |--------------------------------------------------------------------------
    | AGENCES
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/agences',
        [AgenceController::class, 'index']
    );

    Route::post(
        '/agences',
        [AgenceController::class, 'store']
    );

    Route::get(
        '/agences/{id}',
        [AgenceController::class, 'show']
    );

    Route::delete(
        '/agences/{id}',
        [AgenceController::class, 'destroy']
    );


    /*
    |--------------------------------------------------------------------------
    | TRAJETS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/trajets',
        [TrajetController::class, 'index']
    );

    Route::post(
        '/trajets',
        [TrajetController::class, 'store']
    );

    Route::get(
        '/trajets/{id}',
        [TrajetController::class, 'show']
    );

    Route::put(
        '/trajets/{id}',
        [TrajetController::class, 'update']
    );

    Route::delete(
        '/trajets/{id}',
        [TrajetController::class, 'destroy']
    );


    /*
    |--------------------------------------------------------------------------
    | RÉSERVATIONS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/reservations',
        [ReservationController::class, 'index']
    );

    Route::post(
        '/reservations',
        [ReservationController::class, 'store']
    );

    Route::get(
        '/reservations/{id}',
        [ReservationController::class, 'show']
    );

    Route::delete(
        '/reservations/{id}',
        [ReservationController::class, 'destroy']
    );


    /*
    |--------------------------------------------------------------------------
    | PAIEMENTS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/paiements',
        [PaiementController::class, 'index']
    );

    Route::get(
        '/paiements/{id}',
        [PaiementController::class, 'show']
    );

    Route::delete(
        '/paiements/{id}',
        [PaiementController::class, 'destroy']
    );


    /*
    |--------------------------------------------------------------------------
    | BILLETS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/billets',
        [BilletController::class, 'index']
    );

    Route::post(
        '/billets',
        [BilletController::class, 'store']
    );


    /*
    |--------------------------------------------------------------------------
    | AVIS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/avis',
        [AvisController::class, 'index']
    );

    Route::post(
        '/avis',
        [AvisController::class, 'store']
    );

    Route::get(
        '/avis/{id}',
        [AvisController::class, 'show']
    );

    Route::delete(
        '/avis/{id}',
        [AvisController::class, 'destroy']
    );


    /*
    |--------------------------------------------------------------------------
    | ACHATS
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/achats',
        [AchatController::class, 'index']
    )->name('achats.index');

    Route::post(
        '/achats',
        [AchatController::class, 'store']
    )->name('achats.store');

    Route::get(
        '/achats/{id}',
        [AchatController::class, 'show']
    )->name('achats.show');

    Route::delete(
        '/achats/{id}',
        [AchatController::class, 'destroy']
    )->name('achats.destroy');


    /*
    |--------------------------------------------------------------------------
    | ESPACE AGENT
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/agent/dashboard',
        [AgentController::class, 'dashboard']
    )->name('agent.dashboard');

});

/*
|--------------------------------------------------------------------------
| BILLET PUBLIC
|--------------------------------------------------------------------------
*/

Route::get(
    '/billet/{qr_code}',
    [BilletController::class, 'publicTicket']
)->name('billet.public');

/*
|--------------------------------------------------------------------------
| API - AUTHENTIFICATION
|--------------------------------------------------------------------------
*/

Route::post(
    '/register',
    [AuthController::class, 'register']
);

Route::post(
    '/login',
    [AuthController::class, 'login']
);

Route::middleware('auth:sanctum')->group(function () {

    Route::get(
        '/me',
        [AuthController::class, 'me']
    );

    Route::post(
        '/logout',
        [AuthController::class, 'logout']
    );


    /*
    |--------------------------------------------------------------------------
    | API SIÈGES
    |--------------------------------------------------------------------------
    */

});


/*
|--------------------------------------------------------------------------
| AUTHENTIFICATION WEB
|--------------------------------------------------------------------------
*/



/*
|--------------------------------------------------------------------------
| ADMIN — SUPERVISION
|--------------------------------------------------------------------------
|
| Vue d'ensemble, transactions, activité des agences, journal d'activité.
| Lecture seule ; rôle admin vérifié dans SupervisionController.
| Voir docs/supervision.md.
|
*/

Route::middleware(['auth', 'agence.active'])->prefix('admin/supervision')->name('admin.supervision')->group(function () {
    $s = \App\Http\Controllers\SupervisionController::class;

    Route::get('/', [$s, 'index']);
    Route::get('/transactions', [$s, 'transactions'])->name('.transactions');
    Route::get('/agences', [$s, 'agences'])->name('.agences');
    Route::get('/agences/{agence}', [$s, 'agence'])->whereNumber('agence')->name('.agence');
    Route::get('/journal', [$s, 'journal'])->name('.journal');
});

/*
|--------------------------------------------------------------------------
| PAIEMENT DIRECT AUX AGENCES (OPTION 3) — CRÉDIT TOKENDE ET COMPTE MTN
|--------------------------------------------------------------------------
|
| Déclarées seulement si TOKENDE_PAIEMENT_AGENCES_ACTIF=true. Tant que le
| drapeau est faux, ces pages n'existent pas et les menus ne les montrent
| pas (Route::has). Voir docs/paiement-agences.md.
|
*/

if (config('tokende.paiement_agences.actif')) {
    Route::middleware(['auth', 'agence.active'])->group(function () {
        $c = \App\Http\Controllers\CreditAgenceController::class;

        Route::get('/agent/credit', [$c, 'agent'])->name('agent.credit');
        Route::post('/agent/credit/recharger', [$c, 'agentRecharger'])->name('agent.credit.recharger');
        Route::post('/agent/credit/compte', [$c, 'agentCompte'])->name('agent.credit.compte');
        Route::post('/agent/credit/compte/tester', [$c, 'agentTesterCompte'])->name('agent.credit.compte.tester');
        Route::post('/agent/credit/transactions/{reference}/verifier', [$c, 'agentVerifier'])->name('agent.credit.verifier');
        Route::post('/agent/credit/transactions/{reference}/rembourse', [$c, 'agentRembourse'])->name('agent.credit.rembourse');

        Route::get('/admin/credit-agences', [$c, 'adminIndex'])->name('admin.credit');
        Route::get('/admin/credit-agences/{agence}', [$c, 'adminAgence'])->whereNumber('agence')->name('admin.credit.agence');
        Route::post('/admin/credit-agences/{agence}/ajuster', [$c, 'adminAjuster'])->whereNumber('agence')->name('admin.credit.ajuster');
        Route::post('/admin/credit-agences/{agence}/compte', [$c, 'adminCompte'])->whereNumber('agence')->name('admin.credit.compte');
        Route::post('/admin/credit-agences/{agence}/compte/tester', [$c, 'adminTesterCompte'])->whereNumber('agence')->name('admin.credit.compte.tester');
        Route::post('/admin/credit-agences/{agence}/compte/desactiver', [$c, 'adminDesactiverCompte'])->whereNumber('agence')->name('admin.credit.compte.desactiver');
        Route::post('/admin/credit-agences/transactions/{reference}/verifier', [$c, 'adminVerifier'])->name('admin.credit.verifier');
        Route::post('/admin/credit-agences/transactions/{reference}/rembourse', [$c, 'adminRembourse'])->name('admin.credit.rembourse');
    });
}


require __DIR__ . '/auth.php';