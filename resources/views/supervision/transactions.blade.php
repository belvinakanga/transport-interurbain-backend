{{-- Supervision — toutes les transactions. --}}
@php
    $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' FCFA';
    $badge = fn ($f) => ['ok' => 'tk-badge-green', 'attente' => 'tk-badge-orange', 'echec' => 'tk-badge-red'][$f] ?? 'tk-badge-slate';
@endphp

<x-layouts.admin :header="'Supervision — transactions'">
<div class="tk-page">

    @include('supervision._onglets', ['titre' => 'Transactions', 'sousTitre' => 'Ventes, paiements OpenPay, paiements MTN directs aux agences, recharges et mouvements de crédit.'])

    <form method="GET" class="tk-card mb-6 grid gap-4 p-6 md:grid-cols-3 xl:grid-cols-6">
        <div>
            <label class="tk-form-label" for="du">Du</label>
            <input id="du" type="date" name="du" value="{{ $f['du']->format('Y-m-d') }}" class="tk-input w-full">
        </div>
        <div>
            <label class="tk-form-label" for="au">Au</label>
            <input id="au" type="date" name="au" value="{{ $f['au']->format('Y-m-d') }}" class="tk-input w-full">
        </div>
        <div>
            <label class="tk-form-label" for="type">Type</label>
            <select id="type" name="type" class="tk-input w-full">
                <option value="">Tous</option>
                @foreach($types as $k => $l)<option value="{{ $k }}" @selected($f['type'] === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="tk-form-label" for="agence_id">Agence</label>
            <select id="agence_id" name="agence_id" class="tk-input w-full">
                <option value="">Toutes</option>
                @foreach($agences as $id => $nom)<option value="{{ $id }}" @selected($f['agence_id'] === $id)>{{ $nom }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="tk-form-label" for="statut">Statut</label>
            <select id="statut" name="statut" class="tk-input w-full">
                <option value="">Tous</option>
                @foreach(['ok' => 'Réussi', 'attente' => 'En attente', 'echec' => 'Échec / à rembourser'] as $k => $l)<option value="{{ $k }}" @selected($f['statut'] === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="tk-form-label" for="q">Recherche</label>
            <input id="q" type="search" name="q" value="{{ $f['q'] }}" placeholder="Référence, client, téléphone…" class="tk-input w-full">
        </div>
        <div class="flex gap-2 md:col-span-3 xl:col-span-6">
            <button class="tk-btn tk-btn-navy"><i class="fa-solid fa-filter"></i> Filtrer</button>
            <a href="{{ route('admin.supervision.transactions') }}" class="tk-btn tk-btn-ghost">Réinitialiser</a>
            <a href="{{ request()->fullUrlWithQuery(['format' => 'csv', 'page' => null]) }}" class="tk-btn tk-btn-ghost ml-auto"><i class="fa-solid fa-file-csv"></i> Exporter (CSV)</a>
        </div>
    </form>

    @if($totaux->isNotEmpty())
        <div class="mb-6 flex flex-wrap gap-3">
            @foreach($totaux as $type => $t)
                <div class="tk-card px-4 py-3 text-sm">
                    <span class="text-slate-500">{{ $types[$type] }}</span>
                    <span class="ml-2 font-bold tabular-nums">{{ $t['nombre'] }}</span>
                    <span class="ml-2 tabular-nums text-slate-500">{{ $fcfa($t['montant']) }}</span>
                </div>
            @endforeach
        </div>
    @endif

    <div class="tk-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="tk-table">
                <thead><tr><th>Date</th><th>Type</th><th>Référence</th><th>Agence</th><th>Client</th><th class="text-right">Montant</th><th>Statut</th><th>Détail</th></tr></thead>
                <tbody>
                    @forelse($lignes as $l)
                        <tr>
                            <td class="whitespace-nowrap tabular-nums">{{ $l['date']->format('d/m/Y H:i') }}</td>
                            <td class="whitespace-nowrap">{{ $l['type_libelle'] }}</td>
                            <td class="font-mono text-xs">{{ $l['reference'] }}</td>
                            <td>@if($l['agence_id'])<a class="hover:text-brand" href="{{ route('admin.supervision.agence', $l['agence_id']) }}">{{ $l['agence'] }}</a>@else — @endif</td>
                            <td>{{ $l['client'] ?: '—' }}@if($l['telephone'])<br><span class="font-mono text-xs text-slate-400">{{ $l['telephone'] }}</span>@endif</td>
                            <td class="whitespace-nowrap text-right tabular-nums {{ $l['montant'] < 0 ? 'text-red-600' : '' }}">{{ $fcfa($l['montant']) }}</td>
                            <td>@if($l['type'] !== 'credit')<span class="tk-badge {{ $badge($l['famille']) }}">{{ $l['statut'] }}</span>@endif</td>
                            <td class="text-xs text-slate-500">{{ $l['detail'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="tk-empty">Aucune transaction pour ces filtres.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4">{{ $lignes->links() }}</div>
    </div>

</div>
</x-layouts.admin>
