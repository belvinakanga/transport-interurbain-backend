{{-- Lignes du journal. $journal = collection de JournalActivite. --}}
@php
    $couleur = fn (string $action) => match (true) {
        str_ends_with($action, '.supprime'), $action === 'session.echec', $action === 'agence.suspendue' => 'tk-badge-red',
        str_ends_with($action, '.cree') => 'tk-badge-green',
        str_starts_with($action, 'session.') => 'tk-badge-slate',
        default => 'tk-badge-navy',
    };
@endphp
<ul class="divide-y divide-slate-100">
    @forelse($journal as $j)
        <li class="flex gap-3 px-6 py-3 text-sm">
            <span class="w-24 shrink-0 tabular-nums text-slate-400">{{ $j->created_at?->format('d/m H:i') }}</span>
            <div class="min-w-0 flex-1">
                <p class="text-slate-700">
                    <span class="tk-badge {{ $couleur($j->action) }} mr-1">{{ $j->libelleSujet() }}</span>
                    {{ $j->description }}
                </p>
                <p class="mt-0.5 text-xs text-slate-400">
                    {{ $j->user?->name ?? 'Système' }}@if($j->role) · {{ $j->role }}@endif
                    @if(($afficherAgence ?? true) && $j->agence) · {{ $j->agence->nom_agence }}@endif
                </p>
                @if($j->changements)
                    <details class="mt-1 text-xs text-slate-500">
                        <summary class="cursor-pointer">Modifications</summary>
                        <ul class="mt-1 space-y-0.5">
                            @foreach($j->changements as $champ => $val)
                                <li><span class="font-mono">{{ $champ }}</span> :
                                    @if(is_array($val)) {{ json_encode($val[0] ?? null, JSON_UNESCAPED_UNICODE) }} → {{ json_encode($val[1] ?? null, JSON_UNESCAPED_UNICODE) }}
                                    @else {{ $val }} @endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </div>
        </li>
    @empty
        <li class="tk-empty">Aucune activité enregistrée.</li>
    @endforelse
</ul>
