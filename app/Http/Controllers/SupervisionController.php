<?php

namespace App\Http\Controllers;

use App\Models\Achat;
use App\Models\Agence;
use App\Models\Billet;
use App\Models\JournalActivite;
use App\Models\Paiement;
use App\Models\TransactionMtn;
use App\Models\Trajet;
use App\Models\User;
use App\Services\Supervision\FluxTransactions;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Supervision de la plateforme par l'administrateur : vue d'ensemble,
 * toutes les transactions, activité de chaque agence, journal d'activité.
 *
 * Lecture seule, sauf les actions existantes (suspendre une agence…)
 * vers lesquelles les pages renvoient. Voir docs/supervision.md.
 */
class SupervisionController extends Controller
{
    public function __construct(private readonly FluxTransactions $flux)
    {
    }

    /* =========================== VUE D'ENSEMBLE =========================== */

    public function index(Request $request): View
    {
        $this->exigerAdmin();
        [$du, $au, $jours] = $this->periode($request);

        $ventes = Achat::with('trajet:id,agence_id')
            ->where('statut', 'payé')
            ->whereBetween('created_at', [$du, $au])
            ->get(['id', 'trajet_id', 'montant', 'commission_tokende', 'created_at']);

        $agences = Agence::orderBy('nom_agence')->get();
        $parAgence = $ventes->groupBy(fn ($a) => $a->trajet?->agence_id);

        $mtn = Schema::hasTable('transactions_mtn');
        $seuil = (float) config('tokende.paiement_agences.seuil_alerte', 0);
        $optionAgences = (bool) config('tokende.paiement_agences.actif');

        $alertes = [
            'mtn_bloquees' => $mtn ? TransactionMtn::whereIn('statut', [TransactionMtn::EN_ATTENTE, TransactionMtn::REUSSIE])
                ->where('created_at', '<', now()->subMinutes(15))->count() : 0,
            'a_rembourser' => $mtn ? TransactionMtn::where('statut', TransactionMtn::A_REMBOURSER)->count() : 0,
            'credit_bas' => $optionAgences ? $agences->where('actif', true)->filter(fn ($a) => (float) $a->credit_solde < $seuil)->count() : 0,
            'paiements_echoues' => Paiement::whereBetween('created_at', [$du, $au])
                ->whereIn('statut', ['échoué', 'failed', 'echoue', 'rejected', 'expired'])->count(),
            'echecs_connexion' => JournalActivite::where('action', 'session.echec')->where('created_at', '>=', now()->subDay())->count(),
            'agences_inactives' => $agences->where('actif', true)
                ->filter(fn ($a) => !$parAgence->has($a->id))->count(),
        ];

        return view('supervision.index', [
            'jours' => $jours,
            'kpi' => [
                'ca' => (float) $ventes->sum('montant'),
                'commission' => (float) $ventes->sum('commission_tokende'),
                'ventes' => $ventes->count(),
                'billets' => Billet::whereBetween('created_at', [$du, $au])->count(),
                'agences_actives' => $agences->where('actif', true)->count(),
                'agences_suspendues' => $agences->where('actif', false)->count(),
                'nouveaux_clients' => User::where('role', 'user')->whereBetween('created_at', [$du, $au])->count(),
            ],
            'alertes' => $alertes,
            'courbe' => $this->parJour($ventes, $du, $jours),
            'top' => $agences->map(fn ($a) => [
                'agence' => $a,
                'ca' => (float) ($parAgence[$a->id] ?? collect())->sum('montant'),
                'ventes' => ($parAgence[$a->id] ?? collect())->count(),
            ])->sortByDesc('ca')->take(5)->values(),
            'activite' => JournalActivite::with(['user:id,name', 'agence:id,nom_agence'])->latest('id')->take(15)->get(),
        ]);
    }

    /* ============================ TRANSACTIONS ============================ */

    public function transactions(Request $request): View|StreamedResponse
    {
        $this->exigerAdmin();
        $f = $this->filtres($request);
        $lignes = $this->flux->lister($f);

        if ($request->query('format') === 'csv') {
            return $this->csv('transactions', ['Date', 'Type', 'Référence', 'Agence', 'Client', 'Téléphone', 'Montant', 'Statut', 'Détail'],
                $lignes->map(fn ($l) => [
                    $l['date']->format('Y-m-d H:i'), $l['type_libelle'], $l['reference'], $l['agence'], $l['client'],
                    $l['telephone'], $l['montant'], $l['statut'], $l['detail'],
                ]));
        }

        $totaux = $lignes->groupBy('type')->map(fn ($g) => ['nombre' => $g->count(), 'montant' => $g->sum('montant')]);

        return view('supervision.transactions', [
            'lignes' => $this->paginer($lignes, $request, 50),
            'totaux' => $totaux,
            'f' => $f,
            'agences' => Agence::orderBy('nom_agence')->pluck('nom_agence', 'id'),
            'types' => FluxTransactions::TYPES,
        ]);
    }

    /* =============================== AGENCES =============================== */

    public function agences(Request $request): View
    {
        $this->exigerAdmin();
        [$du, $au, $jours] = $this->periode($request);

        $ventes = Achat::with('trajet:id,agence_id')
            ->where('statut', 'payé')
            ->whereBetween('created_at', [$du, $au])
            ->get(['id', 'trajet_id', 'montant', 'commission_tokende'])
            ->groupBy(fn ($a) => $a->trajet?->agence_id);

        $derniere = JournalActivite::whereNotNull('agence_id')
            ->selectRaw('agence_id, max(created_at) as derniere')
            ->groupBy('agence_id')->pluck('derniere', 'agence_id');

        $aVenir = Trajet::where('date_depart', '>=', today()->toDateString())
            ->selectRaw('agence_id, count(*) as n')->groupBy('agence_id')->pluck('n', 'agence_id');

        $agents = User::where('role', 'agent')->selectRaw('agence_id, count(*) as n')->groupBy('agence_id')->pluck('n', 'agence_id');

        $aRembourser = Schema::hasTable('transactions_mtn')
            ? TransactionMtn::where('statut', TransactionMtn::A_REMBOURSER)->selectRaw('agence_id, count(*) as n')->groupBy('agence_id')->pluck('n', 'agence_id')
            : collect();

        $lignes = Agence::with('compteMtn')->orderBy('nom_agence')->get()->map(fn (Agence $a) => [
            'agence' => $a,
            'ventes' => ($ventes[$a->id] ?? collect())->count(),
            'ca' => (float) ($ventes[$a->id] ?? collect())->sum('montant'),
            'commission' => (float) ($ventes[$a->id] ?? collect())->sum('commission_tokende'),
            'trajets_a_venir' => (int) ($aVenir[$a->id] ?? 0),
            'agents' => (int) ($agents[$a->id] ?? 0),
            'a_rembourser' => (int) ($aRembourser[$a->id] ?? 0),
            'derniere' => isset($derniere[$a->id]) ? Carbon::parse($derniere[$a->id]) : null,
        ]);

        $tri = $request->query('tri', 'ca');
        $lignes = match ($tri) {
            'nom' => $lignes->sortBy(fn ($l) => mb_strtolower($l['agence']->nom_agence)),
            'activite' => $lignes->sortByDesc(fn ($l) => $l['derniere']?->timestamp ?? 0),
            default => $lignes->sortByDesc('ca'),
        };

        return view('supervision.agences', [
            'lignes' => $lignes->values(),
            'jours' => $jours,
            'tri' => $tri,
            'optionAgences' => (bool) config('tokende.paiement_agences.actif'),
            'seuil' => (float) config('tokende.paiement_agences.seuil_alerte', 0),
        ]);
    }

    public function agence(Request $request, Agence $agence): View
    {
        $this->exigerAdmin();
        [$du, $au, $jours] = $this->periode($request);

        $ventes = Achat::whereHas('trajet', fn ($q) => $q->where('agence_id', $agence->id))
            ->where('statut', 'payé')
            ->whereBetween('created_at', [$du, $au])
            ->get(['id', 'montant', 'commission_tokende', 'montant_base', 'created_at']);

        $agents = User::where('agence_id', $agence->id)->where('role', 'agent')->get(['id', 'name', 'email', 'created_at']);
        $connexions = JournalActivite::whereIn('user_id', $agents->pluck('id'))
            ->where('action', 'like', 'session.connexion%')
            ->selectRaw('user_id, max(created_at) as derniere')->groupBy('user_id')->pluck('derniere', 'user_id');

        return view('supervision.agence', [
            'agence' => $agence->load('compteMtn'),
            'jours' => $jours,
            'kpi' => [
                'ca' => (float) $ventes->sum('montant'),
                'recette_agence' => (float) $ventes->sum('montant_base'),
                'commission' => (float) $ventes->sum('commission_tokende'),
                'ventes' => $ventes->count(),
                'billets' => Billet::whereHas('reservation.trajet', fn ($q) => $q->where('agence_id', $agence->id))
                    ->whereBetween('created_at', [$du, $au])->count(),
            ],
            'courbe' => $this->parJour($ventes, $du, $jours),
            'agents' => $agents->map(fn ($u) => ['user' => $u, 'derniere' => isset($connexions[$u->id]) ? Carbon::parse($connexions[$u->id]) : null]),
            'trajets' => Trajet::where('agence_id', $agence->id)->where('date_depart', '>=', today()->toDateString())
                ->orderBy('date_depart')->orderBy('heure_depart')->take(8)->get(),
            'transactions' => $this->flux->lister(['du' => $du, 'au' => $au, 'agence_id' => $agence->id])->take(15),
            'journal' => JournalActivite::with('user:id,name')->where('agence_id', $agence->id)->latest('id')->take(25)->get(),
            'optionAgences' => (bool) config('tokende.paiement_agences.actif'),
        ]);
    }

    /* =============================== JOURNAL =============================== */

    public function journal(Request $request): View|StreamedResponse
    {
        $this->exigerAdmin();
        $f = $this->filtres($request);

        $requete = JournalActivite::with(['user:id,name,email', 'agence:id,nom_agence'])
            ->whereBetween('created_at', [$f['du'], $f['au']])
            ->when($f['agence_id'], fn ($q, $id) => $q->where('agence_id', $id))
            ->when($request->query('sujet'), fn ($q, $s) => $q->where('sujet_type', $s))
            ->when($request->query('role'), fn ($q, $r) => $q->where('role', $r))
            ->when($f['q'], fn ($q, $t) => $q->where(fn ($w) => $w
                ->where('description', 'like', "%{$t}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$t}%")->orWhere('email', 'like', "%{$t}%"))))
            ->latest('id');

        if ($request->query('format') === 'csv') {
            return $this->csv('journal', ['Date', 'Utilisateur', 'Rôle', 'Agence', 'Action', 'Description', 'Changements', 'IP'],
                $requete->limit(20000)->get()->map(fn ($j) => [
                    $j->created_at?->format('Y-m-d H:i:s'), $j->user?->name, $j->role, $j->agence?->nom_agence, $j->action,
                    $j->description, $j->changements ? json_encode($j->changements, JSON_UNESCAPED_UNICODE) : '', $j->ip,
                ]));
        }

        return view('supervision.journal', [
            'lignes' => $requete->paginate(50)->withQueryString(),
            'f' => $f,
            'agences' => Agence::orderBy('nom_agence')->pluck('nom_agence', 'id'),
            'sujets' => JournalActivite::SUJETS,
        ]);
    }

    /* =============================== OUTILS =============================== */

    /** @return array{0: Carbon, 1: Carbon, 2: int} */
    private function periode(Request $request): array
    {
        $jours = (int) $request->query('periode', 30);
        $jours = in_array($jours, [1, 7, 30, 90, 365], true) ? $jours : 30;

        return [now()->subDays($jours - 1)->startOfDay(), now()->endOfDay(), $jours];
    }

    private function filtres(Request $request): array
    {
        $date = function (?string $v, Carbon $defaut) {
            try {
                return $v ? Carbon::parse($v) : $defaut;
            } catch (\Throwable) {
                return $defaut;
            }
        };

        $du = $date($request->query('du'), now()->subDays(29))->startOfDay();
        $au = $date($request->query('au'), now())->endOfDay();

        return [
            'du' => $du,
            'au' => $au->lessThan($du) ? $du->copy()->endOfDay() : $au,
            'type' => array_key_exists((string) $request->query('type'), FluxTransactions::TYPES) ? $request->query('type') : null,
            'agence_id' => $request->integer('agence_id') ?: null,
            'statut' => in_array($request->query('statut'), ['ok', 'attente', 'echec'], true) ? $request->query('statut') : null,
            'q' => trim((string) $request->query('q')) ?: null,
        ];
    }

    /** Ventes par jour, jours sans vente compris. */
    private function parJour(Collection $ventes, Carbon $du, int $jours): array
    {
        $groupes = $ventes->groupBy(fn ($a) => $a->created_at->format('Y-m-d'));
        $courbe = [];
        for ($i = 0; $i < $jours; $i++) {
            $j = $du->copy()->addDays($i)->format('Y-m-d');
            $courbe[$j] = (float) ($groupes[$j] ?? collect())->sum('montant');
        }

        return $courbe;
    }

    private function paginer(Collection $lignes, Request $request, int $parPage): LengthAwarePaginator
    {
        $page = max(1, $request->integer('page', 1));

        return (new LengthAwarePaginator($lignes->forPage($page, $parPage)->values(), $lignes->count(), $parPage, $page, [
            'path' => $request->url(),
        ]))->withQueryString();
    }

    private function csv(string $nom, array $entetes, Collection $lignes): StreamedResponse
    {
        return response()->streamDownload(function () use ($entetes, $lignes) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel : UTF-8
            fputcsv($out, $entetes, ';', '"', '');
            foreach ($lignes as $l) {
                // Une cellule commençant par = + - @ serait lue comme une formule.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $l), ';', '"', '');
            }
            fclose($out);
        }, "tokende-{$nom}-" . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function exigerAdmin(): void
    {
        if (auth()->user()?->role !== 'admin') {
            abort(403, 'Accès réservé à l’administration.');
        }
    }
}
