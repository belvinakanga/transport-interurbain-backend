<?php

namespace App\Http\Controllers;

use App\Models\Agence;
use App\Models\AgenceCompteMtn;
use App\Models\TransactionMtn;
use App\Services\PaiementAgences\CompteMtnService;
use App\Services\PaiementAgences\CreditAgenceService;
use App\Services\PaiementAgences\MtnMomoIdentifiants;
use App\Services\PaiementAgences\TransactionsMtnService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Crédit Tokende et compte MTN MoMo des agences (option 3).
 *
 * Agent  : /agent/credit — son agence uniquement.
 * Admin  : /admin/credit-agences — toutes les agences, plus l'ajustement
 *          manuel du crédit.
 *
 * Routes déclarées seulement si TOKENDE_PAIEMENT_AGENCES_ACTIF est vrai.
 */
class CreditAgenceController extends Controller
{
    public function __construct(private readonly TransactionsMtnService $transactions)
    {
    }

    /* ============================== AGENT ============================== */

    public function agent(): View
    {
        return $this->espace($this->agenceDeLAgent(), 'agent');
    }

    public function agentRecharger(Request $request): RedirectResponse
    {
        $agence = $this->agenceDeLAgent();
        $minimum = (float) config('tokende.paiement_agences.recharge_minimum', 0);

        $valide = $request->validate([
            'montant' => ['required', 'numeric', 'min:' . $minimum, 'max:10000000'],
            'telephone' => ['required', 'string', 'regex:/^242\d{9}$/'],
        ], [
            'montant.min' => 'La recharge minimale est de ' . number_format($minimum, 0, ',', ' ') . ' FCFA.',
            'telephone.regex' => 'Numéro invalide. Utilisez le format 242XXXXXXXXX.',
        ]);

        $t = $this->transactions->initierRecharge($agence, $request->user(), (float) $valide['montant'], $valide['telephone']);

        return back()->with(
            $t->statut === TransactionMtn::ERREUR ? 'error' : 'success',
            $t->statut === TransactionMtn::ERREUR
                ? 'La demande de recharge n’a pas pu être envoyée : ' . $t->message
                : 'Demande envoyée. Validez le paiement sur le téléphone ' . $t->telephone . ', puis cliquez sur « Vérifier ».',
        );
    }

    public function agentCompte(Request $request): RedirectResponse
    {
        return $this->enregistrerCompte($request, $this->agenceDeLAgent());
    }

    public function agentTesterCompte(): RedirectResponse
    {
        return $this->testerCompte($this->agenceDeLAgent());
    }

    public function agentVerifier(string $reference): RedirectResponse
    {
        return $this->verifier($this->transactionDe($this->agenceDeLAgent(), $reference));
    }

    public function agentRembourse(string $reference): RedirectResponse
    {
        return $this->marquerRembourse($this->transactionDe($this->agenceDeLAgent(), $reference));
    }

    /* ============================== ADMIN ============================== */

    public function adminIndex(): View
    {
        $this->exigerAdmin();

        $agences = Agence::with('compteMtn')->orderBy('nom_agence')->get();
        $aRembourser = TransactionMtn::with(['agence', 'user'])
            ->where('statut', TransactionMtn::A_REMBOURSER)
            ->latest()
            ->get();

        return view('credit-agences.index', [
            'agences' => $agences,
            'aRembourser' => $aRembourser,
            'seuil' => (float) config('tokende.paiement_agences.seuil_alerte', 0),
            'tokendeConfigure' => MtnMomoIdentifiants::tokendeConfigure(),
        ]);
    }

    public function adminAgence(Agence $agence): View
    {
        $this->exigerAdmin();

        return $this->espace($agence, 'admin');
    }

    public function adminAjuster(Request $request, Agence $agence): RedirectResponse
    {
        $this->exigerAdmin();

        $valide = $request->validate([
            'montant' => ['required', 'numeric', 'not_in:0', 'between:-10000000,10000000'],
            'motif' => ['required', 'string', 'max:200'],
        ]);

        CreditAgenceService::ajuster($agence, (float) $valide['montant'], 'Ajustement — ' . $valide['motif'], $request->user()->id);

        return back()->with('success', 'Crédit ajusté.');
    }

    public function adminCompte(Request $request, Agence $agence): RedirectResponse
    {
        $this->exigerAdmin();

        return $this->enregistrerCompte($request, $agence);
    }

    public function adminTesterCompte(Agence $agence): RedirectResponse
    {
        $this->exigerAdmin();

        return $this->testerCompte($agence);
    }

    public function adminDesactiverCompte(Agence $agence): RedirectResponse
    {
        $this->exigerAdmin();

        $agence->compteMtn?->forceFill(['actif' => false])->save();

        return back()->with('success', 'Encaissement en ligne suspendu pour cette agence.');
    }

    public function adminVerifier(string $reference): RedirectResponse
    {
        $this->exigerAdmin();

        return $this->verifier(TransactionMtn::where('reference', $reference)->firstOrFail());
    }

    public function adminRembourse(string $reference): RedirectResponse
    {
        $this->exigerAdmin();

        return $this->marquerRembourse(TransactionMtn::where('reference', $reference)->firstOrFail());
    }

    /* ============================== COMMUN ============================= */

    private function espace(Agence $agence, string $mode): View
    {
        $agence->load('compteMtn');

        return view('credit-agences.espace', [
            'mode' => $mode,
            'agence' => $agence,
            'compte' => $agence->compteMtn,
            'compteComplet' => CompteMtnService::complet($agence->compteMtn),
            'solde' => (float) $agence->credit_solde,
            'soldeBas' => CreditAgenceService::soldeBas($agence),
            'seuil' => (float) config('tokende.paiement_agences.seuil_alerte', 0),
            'minimum' => (float) config('tokende.paiement_agences.recharge_minimum', 0),
            'commissionParBillet' => (float) config('tokende.frais_service.commission', 0),
            'rechargePossible' => MtnMomoIdentifiants::tokendeConfigure(),
            'mouvements' => $agence->mouvementsCredit()->latest('id')->paginate(25),
            'recharges' => TransactionMtn::where('agence_id', $agence->id)
                ->where('objet', TransactionMtn::RECHARGE)
                ->latest()->take(10)->get(),
            'billets' => TransactionMtn::with('user')
                ->where('agence_id', $agence->id)
                ->where('objet', TransactionMtn::BILLET)
                ->latest()->take(20)->get(),
            'masquer' => fn (?string $v) => AgenceCompteMtn::masquer($v),
        ]);
    }

    private function enregistrerCompte(Request $request, Agence $agence): RedirectResponse
    {
        $nouveau = !CompteMtnService::complet($agence->compteMtn);
        $requis = $nouveau ? 'required' : 'nullable';

        $valide = $request->validate([
            'numero_marchand' => ['required', 'string', 'regex:/^242\d{9}$/'],
            'subscription_key' => [$requis, 'string', 'max:255'],
            'api_user' => [$requis, 'string', 'max:255'],
            'api_key' => [$requis, 'string', 'max:255'],
        ], [
            'numero_marchand.regex' => 'Numéro invalide. Utilisez le format 242XXXXXXXXX.',
        ]);

        CompteMtnService::enregistrer($agence, $valide);

        return back()->with('success', 'Compte MTN enregistré. Cliquez sur « Tester la connexion » pour l’activer.');
    }

    private function testerCompte(Agence $agence): RedirectResponse
    {
        $compte = $agence->compteMtn;
        if (!CompteMtnService::complet($compte)) {
            return back()->with('error', 'Renseignez d’abord les identifiants MTN.');
        }

        return CompteMtnService::tester($compte)
            ? back()->with('success', 'Connexion à MTN réussie : l’encaissement en ligne est actif.')
            : back()->with('error', 'Connexion refusée : ' . $compte->fresh()->derniere_erreur);
    }

    private function verifier(TransactionMtn $t): RedirectResponse
    {
        $t = $this->transactions->synchroniser($t);

        return back()->with('success', 'Statut : ' . $t->libelleStatut() . ($t->message ? ' — ' . $t->message : ''));
    }

    private function marquerRembourse(TransactionMtn $t): RedirectResponse
    {
        if ($t->statut !== TransactionMtn::A_REMBOURSER) {
            return back()->with('error', 'Ce paiement n’est pas à rembourser.');
        }

        $t->update([
            'statut' => TransactionMtn::REMBOURSEE,
            'message' => 'Remboursé, marqué par ' . auth()->user()->name . ' le ' . now()->format('d/m/Y H:i'),
        ]);

        return back()->with('success', 'Paiement marqué comme remboursé.');
    }

    private function agenceDeLAgent(): Agence
    {
        $user = auth()->user();

        if ($user->role !== 'agent' || !$user->agence_id || !$user->agence) {
            abort(403, 'Accès refusé.');
        }

        return $user->agence;
    }

    private function transactionDe(Agence $agence, string $reference): TransactionMtn
    {
        return TransactionMtn::where('reference', $reference)->where('agence_id', $agence->id)->firstOrFail();
    }

    private function exigerAdmin(): void
    {
        if (auth()->user()?->role !== 'admin') {
            abort(403, 'Accès refusé.');
        }
    }
}
