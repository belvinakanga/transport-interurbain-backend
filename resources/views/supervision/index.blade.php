{{-- Supervision — vue d'ensemble de la plateforme. --}}
@php $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' FCFA'; @endphp

<x-layouts.admin :header="'Supervision'">
<div class="tk-page">

    @include('supervision._onglets', ['titre' => 'Supervision', 'sousTitre' => 'Ce qui se passe sur Tokende : ventes, agences, alertes et activité récente.', 'jours' => $jours])

    {{-- Indicateurs --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="tk-stat-navy">
            <p class="text-sm opacity-80">Chiffre d'affaires encaissé</p>
            <div class="mt-1 text-3xl font-extrabold tabular-nums">{{ $fcfa($kpi['ca']) }}</div>
            <p class="mt-2 text-sm opacity-80">{{ $kpi['ventes'] }} vente(s) · {{ $kpi['billets'] }} billet(s)</p>
        </div>
        <div class="tk-stat-brand">
            <p class="text-sm opacity-80">Commission Tokende</p>
            <div class="mt-1 text-3xl font-extrabold tabular-nums">{{ $fcfa($kpi['commission']) }}</div>
            <p class="mt-2 text-sm opacity-80">sur la période</p>
        </div>
        <div class="tk-kpi">
            <span class="tk-label text-slate-500">Agences</span>
            <div class="tk-kpi-value">{{ $kpi['agences_actives'] }}</div>
            <p class="text-sm text-slate-500">actives · {{ $kpi['agences_suspendues'] }} suspendue(s)</p>
        </div>
        <div class="tk-kpi">
            <span class="tk-label text-slate-500">Nouveaux voyageurs</span>
            <div class="tk-kpi-value">{{ $kpi['nouveaux_clients'] }}</div>
            <p class="text-sm text-slate-500">comptes créés sur la période</p>
        </div>
    </div>

    {{-- Alertes --}}
    @php
        $liste = [
            ['a_rembourser', 'paiement(s) MTN à rembourser', route('admin.supervision.transactions', ['type' => 'mtn_billet', 'statut' => 'echec']), 'tk-badge-red'],
            ['mtn_bloquees', 'transaction(s) MTN sans réponse depuis plus de 15 min', route('admin.supervision.transactions', ['statut' => 'attente']), 'tk-badge-orange'],
            ['credit_bas', 'agence(s) active(s) au crédit bas', Route::has('admin.credit') ? route('admin.credit') : null, 'tk-badge-orange'],
            ['paiements_echoues', 'paiement(s) OpenPay échoué(s) sur la période', route('admin.supervision.transactions', ['type' => 'paiement', 'statut' => 'echec']), 'tk-badge-orange'],
            ['echecs_connexion', 'échec(s) de connexion au back-office en 24 h', route('admin.supervision.journal', ['sujet' => 'session', 'q' => 'Échec']), 'tk-badge-red'],
            ['agences_inactives', 'agence(s) active(s) sans aucune vente sur la période', route('admin.supervision.agences', ['tri' => 'activite']), 'tk-badge-slate'],
        ];
        $actives = array_filter($liste, fn ($a) => ($alertes[$a[0]] ?? 0) > 0);
    @endphp
    <div class="tk-card mb-6 p-6">
        <h2 class="mb-3 text-lg font-bold">À surveiller</h2>
        @if(!$actives)
            <p class="tk-alert-success rounded-xl"><i class="fa-solid fa-circle-check"></i> Rien à signaler.</p>
        @else
            <ul class="space-y-2">
                @foreach($actives as [$cle, $texte, $lien, $badge])
                    <li class="flex items-center justify-between gap-3 text-sm">
                        <span><span class="tk-badge {{ $badge }} mr-2 tabular-nums">{{ $alertes[$cle] }}</span>{{ $texte }}</span>
                        @if($lien)<a href="{{ $lien }}" class="tk-btn tk-btn-ghost text-xs">Voir</a>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="mb-6 grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">@include('supervision._courbe', ['courbe' => $courbe])</div>

        <div class="tk-card overflow-hidden">
            <div class="flex items-center justify-between px-6 pt-6">
                <h2 class="text-lg font-bold">Meilleures agences</h2>
                <a href="{{ route('admin.supervision.agences', ['periode' => $jours]) }}" class="text-sm text-brand">Toutes</a>
            </div>
            <ul class="mt-3 divide-y divide-slate-100">
                @forelse($top as $t)
                    <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                        <a href="{{ route('admin.supervision.agence', ['agence' => $t['agence'], 'periode' => $jours]) }}" class="font-semibold hover:text-brand">{{ $t['agence']->nom_agence }}</a>
                        <span class="text-right tabular-nums">{{ $fcfa($t['ca']) }}<br><span class="text-xs text-slate-400">{{ $t['ventes'] }} vente(s)</span></span>
                    </li>
                @empty
                    <li class="tk-empty">Aucune agence.</li>
                @endforelse
            </ul>
        </div>
    </div>

    <div class="tk-card overflow-hidden">
        <div class="flex items-center justify-between px-6 pt-6">
            <h2 class="text-lg font-bold">Activité récente</h2>
            <a href="{{ route('admin.supervision.journal') }}" class="text-sm text-brand">Tout le journal</a>
        </div>
        <div class="mt-3">@include('supervision._journal-lignes', ['journal' => $activite])</div>
    </div>

</div>
</x-layouts.admin>
