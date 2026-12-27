{{-- Supervision — détail d'une agence. --}}
@php
    $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' FCFA';
    $badge = fn ($f) => ['ok' => 'tk-badge-green', 'attente' => 'tk-badge-orange', 'echec' => 'tk-badge-red'][$f] ?? 'tk-badge-slate';
@endphp

<x-layouts.admin :header="'Supervision — ' . $agence->nom_agence">
<div class="tk-page">

    @include('supervision._onglets', ['titre' => $agence->nom_agence, 'sousTitre' => $agence->ville . ($agence->telephone ? ' · ' . $agence->telephone : ''), 'jours' => $jours])

    {{-- Statut et actions --}}
    <div class="tk-card mb-6 flex flex-col gap-4 p-6 md:flex-row md:items-center md:justify-between">
        <div class="flex flex-wrap items-center gap-2 text-sm">
            @if($agence->actif)
                <span class="tk-badge tk-badge-green">Active</span>
            @else
                <span class="tk-badge tk-badge-red">Suspendue</span>
                <span class="text-slate-500">depuis le {{ $agence->desactivee_le?->format('d/m/Y') }}{{ $agence->motif_desactivation ? ' — ' . $agence->motif_desactivation : '' }}</span>
            @endif
            <span class="tk-badge tk-badge-slate">Modèle : {{ $agence->modele_economique }}</span>
            @if($optionAgences)
                <span class="tk-badge {{ $agence->compteMtn?->utilisable() ? 'tk-badge-green' : 'tk-badge-orange' }}">MTN {{ $agence->compteMtn?->utilisable() ? 'actif' : 'non actif' }}</span>
                <span class="tk-badge tk-badge-navy">Crédit {{ $fcfa($agence->credit_solde) }}</span>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.supervision.transactions', ['agence_id' => $agence->id]) }}" class="tk-btn tk-btn-ghost"><i class="fa-solid fa-money-bill-transfer"></i> Transactions</a>
            <a href="{{ route('admin.supervision.journal', ['agence_id' => $agence->id]) }}" class="tk-btn tk-btn-ghost"><i class="fa-solid fa-clock-rotate-left"></i> Journal</a>
            @if(Route::has('admin.credit.agence') && $optionAgences)
                <a href="{{ route('admin.credit.agence', $agence) }}" class="tk-btn tk-btn-ghost"><i class="fa-solid fa-coins"></i> Crédit</a>
            @endif
            <a href="{{ url('/admin/agences/' . $agence->id . '/edit') }}" class="tk-btn tk-btn-ghost"><i class="fa-solid fa-pen"></i> Modifier</a>
            @if($agence->actif)
                <form method="POST" action="{{ route('admin.agences.desactiver', $agence->id) }}" onsubmit="const m = prompt('Motif de la suspension (visible par l’agence) :'); if (m === null) return false; this.motif.value = m; return true;">
                    @csrf @method('PATCH')
                    <input type="hidden" name="motif">
                    <button class="tk-btn tk-btn-accent"><i class="fa-solid fa-ban"></i> Suspendre</button>
                </form>
            @else
                <form method="POST" action="{{ route('admin.agences.activer', $agence->id) }}">
                    @csrf @method('PATCH')
                    <button class="tk-btn tk-btn-navy"><i class="fa-solid fa-rotate-left"></i> Réactiver</button>
                </form>
            @endif
        </div>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="tk-stat-navy">
            <p class="text-sm opacity-80">Encaissé</p>
            <div class="mt-1 text-2xl font-extrabold tabular-nums">{{ $fcfa($kpi['ca']) }}</div>
            <p class="mt-2 text-sm opacity-80">{{ $kpi['ventes'] }} vente(s) · {{ $kpi['billets'] }} billet(s)</p>
        </div>
        <div class="tk-kpi"><span class="tk-label text-slate-500">Recette des billets</span><div class="tk-kpi-value text-2xl">{{ $fcfa($kpi['recette_agence']) }}</div><p class="text-sm text-slate-500">part de l'agence hors frais</p></div>
        <div class="tk-kpi"><span class="tk-label text-slate-500">Commission Tokende</span><div class="tk-kpi-value text-2xl">{{ $fcfa($kpi['commission']) }}</div><p class="text-sm text-slate-500">sur la période</p></div>
        <div class="tk-kpi"><span class="tk-label text-slate-500">Trajets à venir</span><div class="tk-kpi-value text-2xl">{{ $trajets->count() }}{{ $trajets->count() >= 8 ? '+' : '' }}</div><p class="text-sm text-slate-500">programmés</p></div>
    </div>

    <div class="mb-6 grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">@include('supervision._courbe', ['courbe' => $courbe])</div>
        <div class="tk-card overflow-hidden">
            <div class="px-6 pt-6"><h2 class="text-lg font-bold">Équipe</h2></div>
            <ul class="mt-3 divide-y divide-slate-100">
                @forelse($agents as $a)
                    <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                        <span><span class="font-semibold">{{ $a['user']->name }}</span><br><span class="text-xs text-slate-400">{{ $a['user']->email }}</span></span>
                        <span class="text-right text-xs {{ $a['derniere'] ? 'text-slate-500' : 'text-amber-600' }}">{{ $a['derniere'] ? 'Connecté ' . $a['derniere']->locale('fr')->diffForHumans() : 'Jamais connecté (depuis la mise en place du journal)' }}</span>
                    </li>
                @empty
                    <li class="tk-empty">Aucun agent rattaché.</li>
                @endforelse
            </ul>
        </div>
    </div>

    <div class="mb-6 grid gap-6 xl:grid-cols-2">
        <div class="tk-card overflow-hidden">
            <div class="px-6 pt-6"><h2 class="text-lg font-bold">Prochains départs</h2></div>
            <div class="mt-3 overflow-x-auto">
                <table class="tk-table">
                    <thead><tr><th>Départ</th><th>Trajet</th><th class="text-right">Prix</th><th class="text-right">Places libres</th></tr></thead>
                    <tbody>
                        @forelse($trajets as $t)
                            <tr>
                                <td class="whitespace-nowrap">{{ \Carbon\Carbon::parse($t->date_depart)->format('d/m') }} {{ substr($t->heure_depart, 0, 5) }}</td>
                                <td>{{ $t->depart }} → {{ $t->arrivee }}</td>
                                <td class="text-right tabular-nums">{{ $fcfa($t->prix) }}</td>
                                <td class="text-right tabular-nums">{{ $t->places_disponibles }} / {{ $t->places_totales }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="tk-empty">Aucun départ programmé.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="tk-card overflow-hidden">
            <div class="flex items-center justify-between px-6 pt-6">
                <h2 class="text-lg font-bold">Dernières transactions</h2>
                <a href="{{ route('admin.supervision.transactions', ['agence_id' => $agence->id]) }}" class="text-sm text-brand">Toutes</a>
            </div>
            <ul class="mt-3 divide-y divide-slate-100">
                @forelse($transactions as $l)
                    <li class="flex items-center justify-between gap-3 px-6 py-3 text-sm">
                        <span>{{ $l['type_libelle'] }} <span class="font-mono text-xs text-slate-400">{{ $l['reference'] }}</span><br><span class="text-xs text-slate-400">{{ $l['date']->format('d/m H:i') }} · {{ $l['client'] ?: '—' }}</span></span>
                        <span class="text-right tabular-nums">{{ $fcfa($l['montant']) }}@if($l['type'] !== 'credit')<br><span class="tk-badge {{ $badge($l['famille']) }}">{{ $l['statut'] }}</span>@endif</span>
                    </li>
                @empty
                    <li class="tk-empty">Aucune transaction sur la période.</li>
                @endforelse
            </ul>
        </div>
    </div>

    <div class="tk-card overflow-hidden">
        <div class="flex items-center justify-between px-6 pt-6">
            <h2 class="text-lg font-bold">Journal de l'agence</h2>
            <a href="{{ route('admin.supervision.journal', ['agence_id' => $agence->id]) }}" class="text-sm text-brand">Tout</a>
        </div>
        <div class="mt-3">@include('supervision._journal-lignes', ['journal' => $journal, 'afficherAgence' => false])</div>
    </div>

</div>
</x-layouts.admin>
