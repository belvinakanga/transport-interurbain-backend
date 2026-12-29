{{--
    Crédit Tokende et compte MTN MoMo d'une agence (option 3).
    Partagée : $mode = 'agent' (son agence) ou 'admin' (n'importe quelle agence).
--}}
@php
    $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' FCFA';
    $r = fn (string $agent, string $admin, array $p = []) =>
        $mode === 'agent' ? route($agent, $p) : route($admin, array_merge(['agence' => $agence->id], $p));
    $rTx = fn (string $agent, string $admin, string $ref) =>
        $mode === 'agent' ? route($agent, ['reference' => $ref]) : route($admin, ['reference' => $ref]);
    $badge = fn (string $statut) => match ($statut) {
        'finalisee', 'remboursee' => 'tk-badge-green',
        'en_attente', 'reussie' => 'tk-badge-orange',
        'a_rembourser', 'echouee', 'erreur' => 'tk-badge-red',
        default => 'tk-badge-slate',
    };
@endphp

<x-dynamic-component :component="'layouts.' . $mode" :header="'Crédit Tokende'">

<div class="tk-page">

    <div class="tk-page-head flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="tk-page-title">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-orange-50 text-lg text-brand">
                    <i class="fa-solid fa-coins"></i>
                </span>
                Crédit Tokende
                @if($mode === 'admin') <span class="text-slate-400">· {{ $agence->nom_agence }}</span> @endif
            </h1>
            <p class="mt-2 text-sm text-slate-500">
                Les billets vendus en ligne sont payés directement sur le compte MTN MoMo de l'agence.
                La commission Tokende ({{ $fcfa($commissionParBillet) }} par billet) est déduite de ce crédit.
            </p>
        </div>
        @if($mode === 'admin')
            <a href="{{ route('admin.credit') }}" class="tk-btn tk-btn-ghost"><i class="fa-solid fa-arrow-left"></i> Toutes les agences</a>
        @endif
    </div>

    @if ($errors->any())
        <div class="tk-alert-danger mb-6 rounded-xl">
            @foreach ($errors->all() as $e) <p>{{ $e }}</p> @endforeach
        </div>
    @endif

    {{-- ============ INDICATEURS ============ --}}
    <div class="mb-6 grid gap-4 md:grid-cols-3">
        <div class="{{ $solde <= 0 ? 'tk-stat-brand' : 'tk-stat-navy' }}">
            <p class="text-sm opacity-80">Solde du crédit</p>
            <div class="mt-1 text-3xl font-extrabold tabular-nums">{{ $fcfa($solde) }}</div>
            <p class="mt-2 text-sm opacity-80">
                @if($solde <= 0)
                    Crédit épuisé : la vente en ligne est suspendue jusqu'à la recharge.
                @elseif($soldeBas)
                    Solde bas (seuil {{ $fcfa($seuil) }}). Pensez à recharger.
                @else
                    Environ {{ $commissionParBillet > 0 ? number_format(floor($solde / $commissionParBillet), 0, ',', ' ') : '∞' }} billets couverts.
                @endif
            </p>
        </div>

        <div class="tk-kpi">
            <div class="flex items-center justify-between">
                <span class="tk-label text-slate-500">Compte MTN MoMo</span>
                <span class="tk-kpi-icon bg-yellow-50 text-yellow-600"><i class="fa-solid fa-mobile-screen"></i></span>
            </div>
            <div>
                @if($compte?->utilisable())
                    <span class="tk-badge tk-badge-green">Actif</span>
                    <p class="mt-2 text-sm text-slate-500">Vérifié le {{ $compte->verifie_le->format('d/m/Y à H:i') }}</p>
                @elseif($compteComplet)
                    <span class="tk-badge tk-badge-orange">À vérifier</span>
                    <p class="mt-2 text-sm text-slate-500">{{ $compte->derniere_erreur ?? 'Testez la connexion pour activer l’encaissement.' }}</p>
                @else
                    <span class="tk-badge tk-badge-slate">Non configuré</span>
                    <p class="mt-2 text-sm text-slate-500">Renseignez les identifiants fournis par MTN.</p>
                @endif
            </div>
        </div>

        <div class="tk-kpi">
            <div class="flex items-center justify-between">
                <span class="tk-label text-slate-500">Vente en ligne</span>
                <span class="tk-kpi-icon bg-orange-50 text-brand"><i class="fa-solid fa-ticket"></i></span>
            </div>
            <div>
                @if($compte?->utilisable() && $solde >= $commissionParBillet)
                    <span class="tk-badge tk-badge-green">Ouverte</span>
                @else
                    <span class="tk-badge tk-badge-red">Fermée</span>
                @endif
                <p class="mt-2 text-sm text-slate-500">Il faut un compte MTN actif et un crédit suffisant.</p>
            </div>
        </div>
    </div>

    <div class="mb-6 grid gap-6 lg:grid-cols-2">

        {{-- ============ RECHARGE ============ --}}
        <div class="tk-card p-6">
            <h2 class="mb-1 text-lg font-bold">Recharger le crédit</h2>
            <p class="mb-4 text-sm text-slate-500">Paiement MTN Mobile Money vers Tokende. Minimum {{ $fcfa($minimum) }}.</p>

            @if($mode === 'agent')
                @if($rechargePossible)
                    <form method="POST" action="{{ route('agent.credit.recharger') }}" class="space-y-4">
                        @csrf
                        <div>
                            <label class="tk-form-label" for="montant">Montant (FCFA)</label>
                            <input id="montant" name="montant" type="number" min="{{ (int) $minimum }}" step="100" required class="tk-input w-full" value="{{ old('montant', (int) max($minimum, 50000)) }}">
                        </div>
                        <div>
                            <label class="tk-form-label" for="telephone">Numéro MTN qui paie</label>
                            <input id="telephone" name="telephone" type="tel" inputmode="numeric" required class="tk-input w-full" placeholder="242XXXXXXXXX" value="{{ old('telephone', '242') }}">
                        </div>
                        <button class="tk-btn tk-btn-accent"><i class="fa-solid fa-paper-plane"></i> Envoyer la demande</button>
                    </form>
                @else
                    <p class="tk-alert">La recharge en ligne n'est pas encore configurée par Tokende. Contactez l'assistance.</p>
                @endif
            @else
                <form method="POST" action="{{ route('admin.credit.ajuster', $agence) }}" class="space-y-4">
                    @csrf
                    <p class="text-sm text-slate-500">Ajustement manuel : montant positif pour créditer (recharge reçue hors ligne, geste commercial), négatif pour débiter.</p>
                    <div>
                        <label class="tk-form-label" for="montant">Montant (FCFA)</label>
                        <input id="montant" name="montant" type="number" step="1" required class="tk-input w-full" value="{{ old('montant') }}">
                    </div>
                    <div>
                        <label class="tk-form-label" for="motif">Motif</label>
                        <input id="motif" name="motif" type="text" maxlength="200" required class="tk-input w-full" value="{{ old('motif') }}" placeholder="Ex. recharge en espèces du 27/12">
                    </div>
                    <button class="tk-btn tk-btn-navy"><i class="fa-solid fa-scale-balanced"></i> Ajuster le crédit</button>
                </form>
            @endif

            @if($recharges->isNotEmpty())
                <h3 class="mt-6 mb-2 tk-label text-slate-500">Dernières recharges</h3>
                <ul class="divide-y divide-slate-100 text-sm">
                    @foreach($recharges as $t)
                        <li class="flex items-center justify-between gap-3 py-2">
                            <span>{{ $t->created_at->format('d/m H:i') }} · {{ $fcfa($t->montant) }}</span>
                            <span class="flex items-center gap-2">
                                <span class="tk-badge {{ $badge($t->statut) }}">{{ $t->libelleStatut() }}</span>
                                @unless($t->estTerminale())
                                    <form method="POST" action="{{ $rTx('agent.credit.verifier', 'admin.credit.verifier', $t->reference) }}">@csrf<button class="tk-btn tk-btn-ghost text-xs">Vérifier</button></form>
                                @endunless
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- ============ COMPTE MTN ============ --}}
        <div class="tk-card p-6">
            <h2 class="mb-1 text-lg font-bold">Compte marchand MTN MoMo</h2>
            <p class="mb-4 text-sm text-slate-500">
                Identifiants API « Collections » de l'agence, fournis par MTN. L'argent des billets arrive sur ce compte.
                Les clés sont chiffrées et ne sont jamais réaffichées.
            </p>

            <form method="POST" action="{{ $r('agent.credit.compte', 'admin.credit.compte') }}" class="space-y-4" autocomplete="off">
                @csrf
                <div>
                    <label class="tk-form-label" for="numero_marchand">Numéro du porte-monnaie marchand</label>
                    <input id="numero_marchand" name="numero_marchand" type="tel" inputmode="numeric" required class="tk-input w-full" placeholder="242XXXXXXXXX" value="{{ old('numero_marchand', $compte?->numero_marchand ?? '242') }}">
                </div>
                @foreach(['subscription_key' => 'Clé d’abonnement (Ocp-Apim-Subscription-Key)', 'api_user' => 'API User', 'api_key' => 'API Key'] as $champ => $libelle)
                    <div>
                        <label class="tk-form-label" for="{{ $champ }}">{{ $libelle }}</label>
                        <input id="{{ $champ }}" name="{{ $champ }}" type="password" class="tk-input w-full font-mono" @unless($compteComplet) required @endunless
                            placeholder="{{ $compteComplet ? 'Enregistrée : ' . $masquer($compte->{$champ}) . ' — laisser vide pour garder' : '' }}">
                    </div>
                @endforeach
                <div class="flex flex-wrap gap-2">
                    <button class="tk-btn tk-btn-navy"><i class="fa-solid fa-floppy-disk"></i> Enregistrer</button>
                </div>
            </form>

            @if($compteComplet)
                <div class="mt-3 flex flex-wrap gap-2">
                    <form method="POST" action="{{ $r('agent.credit.compte.tester', 'admin.credit.compte.tester') }}">@csrf
                        <button class="tk-btn tk-btn-accent"><i class="fa-solid fa-plug-circle-check"></i> Tester la connexion</button>
                    </form>
                    @if($mode === 'admin' && $compte?->actif)
                        <form method="POST" action="{{ route('admin.credit.compte.desactiver', $agence) }}">@csrf
                            <button class="tk-btn tk-btn-ghost"><i class="fa-solid fa-pause"></i> Suspendre l'encaissement</button>
                        </form>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- ============ PAIEMENTS DE BILLETS ============ --}}
    <div class="tk-card mb-6 overflow-hidden">
        <div class="px-6 pt-6">
            <h2 class="text-lg font-bold">Paiements de billets en ligne</h2>
            <p class="mt-1 text-sm text-slate-500">« À rembourser » : le passager a payé mais la vente n'a pas pu être créée (siège pris entre-temps…). Remboursez-le depuis le compte MTN de l'agence, puis marquez-le.</p>
        </div>
        <div class="mt-4 overflow-x-auto">
            <table class="tk-table">
                <thead><tr><th>Date</th><th>Passager</th><th>Téléphone</th><th>Montant</th><th>Statut</th><th></th></tr></thead>
                <tbody>
                    @forelse($billets as $t)
                        <tr>
                            <td>{{ $t->created_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $t->user?->name ?? '—' }}</td>
                            <td class="font-mono">{{ $t->telephone }}</td>
                            <td class="tabular-nums">{{ $fcfa($t->montant) }}</td>
                            <td><span class="tk-badge {{ $badge($t->statut) }}">{{ $t->libelleStatut() }}</span>
                                @if($t->message) <p class="mt-1 text-xs text-slate-500">{{ $t->message }}</p> @endif</td>
                            <td class="text-right">
                                @unless($t->estTerminale())
                                    <form method="POST" action="{{ $rTx('agent.credit.verifier', 'admin.credit.verifier', $t->reference) }}">@csrf<button class="tk-btn tk-btn-ghost text-xs">Vérifier</button></form>
                                @endunless
                                @if($t->statut === 'a_rembourser')
                                    <form method="POST" action="{{ $rTx('agent.credit.rembourse', 'admin.credit.rembourse', $t->reference) }}" onsubmit="return confirm('Confirmer que le passager a été remboursé ?')">@csrf<button class="tk-btn tk-btn-ghost text-xs">Marquer remboursé</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="tk-empty">Aucun paiement en ligne pour l'instant.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ============ REGISTRE ============ --}}
    <div class="tk-card overflow-hidden">
        <div class="px-6 pt-6"><h2 class="text-lg font-bold">Mouvements du crédit</h2></div>
        <div class="mt-4 overflow-x-auto">
            <table class="tk-table">
                <thead><tr><th>Date</th><th>Type</th><th>Libellé</th><th class="text-right">Montant</th><th class="text-right">Solde après</th></tr></thead>
                <tbody>
                    @forelse($mouvements as $m)
                        <tr>
                            <td>{{ $m->created_at->format('d/m/Y H:i') }}</td>
                            <td><span class="tk-badge {{ $m->type === 'commission' ? 'tk-badge-slate' : ($m->type === 'recharge' ? 'tk-badge-green' : 'tk-badge-navy') }}">{{ ucfirst($m->type) }}</span></td>
                            <td>{{ $m->libelle }}</td>
                            <td class="text-right tabular-nums {{ $m->montant < 0 ? 'text-red-600' : 'text-emerald-700' }}">{{ $m->montant > 0 ? '+' : '' }}{{ $fcfa($m->montant) }}</td>
                            <td class="text-right tabular-nums">{{ $fcfa($m->solde_apres) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="tk-empty">Aucun mouvement.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4">{{ $mouvements->links() }}</div>
    </div>

</div>

</x-dynamic-component>
