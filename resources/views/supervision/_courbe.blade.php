{{-- Barres des ventes par jour. $courbe = ['Y-m-d' => montant]. --}}
@php
    $max = max(1, max($courbe ?: [0]));
    $total = array_sum($courbe);
    $n = count($courbe);
@endphp
<div class="tk-card p-6">
    <div class="mb-4 flex items-baseline justify-between">
        <h2 class="text-lg font-bold">Ventes par jour</h2>
        <span class="text-sm text-slate-500">Total {{ number_format($total, 0, ',', ' ') }} FCFA</span>
    </div>
    @if($total <= 0)
        <p class="tk-empty">Aucune vente sur la période.</p>
    @else
        {{-- Styles en ligne : indépendants du CSS compilé du back-office. --}}
        <div style="display:flex;align-items:flex-end;gap:{{ $n > 60 ? 0 : 2 }}px;height:160px" role="img" aria-label="Ventes par jour sur {{ $n }} jours">
            @foreach($courbe as $jour => $montant)
                <div style="flex:1;min-width:1px;border-radius:3px 3px 0 0;background:#FF6B00;opacity:{{ $montant > 0 ? '0.85' : '0' }};height:{{ max($montant > 0 ? 3 : 0, round($montant / $max * 100)) }}%"
                     title="{{ \Carbon\Carbon::parse($jour)->format('d/m') }} : {{ number_format($montant, 0, ',', ' ') }} FCFA"></div>
            @endforeach
        </div>
        <div class="mt-2 flex justify-between text-xs text-slate-400">
            <span>{{ \Carbon\Carbon::parse(array_key_first($courbe))->format('d/m') }}</span>
            <span>{{ \Carbon\Carbon::parse(array_key_last($courbe))->format('d/m') }}</span>
        </div>
    @endif
</div>
