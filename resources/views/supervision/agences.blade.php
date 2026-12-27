{{-- Supervision — activité de toutes les agences. --}}
@php $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' FCFA'; @endphp

<x-layouts.admin :header="'Supervision — agences'">
<div class="tk-page">

    @include('supervision._onglets', ['titre' => 'Activité des agences', 'sousTitre' => 'Ventes, trajets, équipe et dernière activité de chaque agence.', 'jours' => $jours])

    <div class="tk-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="tk-table">
                <thead>
                    <tr>
                        <th><a href="{{ request()->fullUrlWithQuery(['tri' => 'nom']) }}">Agence @if($tri === 'nom')↓@endif</a></th>
                        <th>Statut</th>
                        <th class="text-right"><a href="{{ request()->fullUrlWithQuery(['tri' => 'ca']) }}">Ventes @if($tri === 'ca')↓@endif</a></th>
                        <th class="text-right">Commission</th>
                        <th class="text-right">Trajets à venir</th>
                        <th class="text-right">Agents</th>
                        @if($optionAgences)<th class="text-right">Crédit</th>@endif
                        <th><a href="{{ request()->fullUrlWithQuery(['tri' => 'activite']) }}">Dernière activité @if($tri === 'activite')↓@endif</a></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($lignes as $l)
                        @php $a = $l['agence']; @endphp
                        <tr>
                            <td class="font-semibold">{{ $a->nom_agence }}<br><span class="text-xs font-normal text-slate-400">{{ $a->ville }}</span></td>
                            <td>
                                @if($a->actif)<span class="tk-badge tk-badge-green">Active</span>@else<span class="tk-badge tk-badge-red">Suspendue</span>@endif
                                @if($l['a_rembourser'])<br><span class="tk-badge tk-badge-red mt-1">{{ $l['a_rembourser'] }} à rembourser</span>@endif
                            </td>
                            <td class="text-right tabular-nums">{{ $fcfa($l['ca']) }}<br><span class="text-xs text-slate-400">{{ $l['ventes'] }} vente(s)</span></td>
                            <td class="text-right tabular-nums">{{ $fcfa($l['commission']) }}</td>
                            <td class="text-right tabular-nums">{{ $l['trajets_a_venir'] }}</td>
                            <td class="text-right tabular-nums">{{ $l['agents'] }}</td>
                            @if($optionAgences)
                                <td class="text-right tabular-nums {{ $a->credit_solde <= 0 ? 'font-bold text-red-600' : ($a->credit_solde < $seuil ? 'text-amber-600' : '') }}">{{ $fcfa($a->credit_solde) }}</td>
                            @endif
                            <td class="whitespace-nowrap text-sm {{ !$l['derniere'] || $l['derniere']->lt(now()->subDays(14)) ? 'text-amber-600' : 'text-slate-500' }}">
                                {{ $l['derniere'] ? $l['derniere']->locale('fr')->diffForHumans() : 'Aucune' }}
                            </td>
                            <td class="text-right"><a class="tk-btn tk-btn-ghost text-xs" href="{{ route('admin.supervision.agence', ['agence' => $a, 'periode' => $jours]) }}">Détail</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="tk-empty">Aucune agence.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
</x-layouts.admin>
