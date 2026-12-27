{{-- Onglets de la supervision + sélecteur de période (si $jours est fourni). --}}
@php
    $onglets = [
        'admin.supervision' => ['Vue d’ensemble', 'fa-gauge-high'],
        'admin.supervision.transactions' => ['Transactions', 'fa-money-bill-transfer'],
        'admin.supervision.agences' => ['Agences', 'fa-building'],
        'admin.supervision.journal' => ['Journal d’activité', 'fa-clock-rotate-left'],
    ];
    $courant = request()->route()->getName();
@endphp

<div class="tk-page-head flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
    <div>
        <h1 class="tk-page-title">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-orange-50 text-lg text-brand">
                <i class="fa-solid fa-binoculars"></i>
            </span>
            {{ $titre }}
        </h1>
        @isset($sousTitre)<p class="mt-2 text-sm text-slate-500">{{ $sousTitre }}</p>@endisset
    </div>

    @isset($jours)
        <form method="GET" class="flex items-center gap-2">
            @foreach(request()->except(['periode', 'page']) as $k => $v)
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
            @endforeach
            <label for="periode" class="tk-label text-slate-500">Période</label>
            <select id="periode" name="periode" class="tk-input" onchange="this.form.submit()">
                @foreach([1 => 'Aujourd’hui', 7 => '7 jours', 30 => '30 jours', 90 => '90 jours', 365 => '12 mois'] as $n => $l)
                    <option value="{{ $n }}" @selected($jours === $n)>{{ $l }}</option>
                @endforeach
            </select>
        </form>
    @endisset
</div>

<nav class="mb-6 flex flex-wrap gap-2" aria-label="Supervision">
    @foreach($onglets as $route => [$libelle, $icone])
        <a href="{{ route($route) }}"
           @class(['tk-btn', 'tk-btn-navy' => $courant === $route || ($route === 'admin.supervision.agences' && $courant === 'admin.supervision.agence'), 'tk-btn-ghost' => !($courant === $route || ($route === 'admin.supervision.agences' && $courant === 'admin.supervision.agence'))])>
            <i class="fa-solid {{ $icone }}"></i> {{ $libelle }}
        </a>
    @endforeach
</nav>
