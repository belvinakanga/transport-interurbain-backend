{{-- Crédit Tokende de toutes les agences (option 3) — administration. --}}
@php $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' FCFA'; @endphp

<x-layouts.admin :header="'Crédit des agences'">

<div class="tk-page">

    <div class="tk-page-head">
        <h1 class="tk-page-title">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-orange-50 text-lg text-brand">
                <i class="fa-solid fa-coins"></i>
            </span>
            Crédit des agences
        </h1>
        <p class="mt-2 text-sm text-slate-500">
            Paiement direct aux agences : chaque agence encaisse sur son compte MTN MoMo, la commission Tokende est déduite de son crédit prépayé.
        </p>
    </div>

    @unless($tokendeConfigure)
        <div class="tk-alert-danger mb-6 rounded-xl">
            Le compte MTN de Tokende n'est pas configuré (TOKENDE_MTN_SUBSCRIPTION_KEY, TOKENDE_MTN_API_USER, TOKENDE_MTN_API_KEY) :
            les agences ne peuvent pas recharger en ligne. Les ajustements manuels restent possibles.
        </div>
    @endunless

    @if($aRembourser->isNotEmpty())
        <div class="tk-card mb-6 overflow-hidden">
            <div class="px-6 pt-6">
                <h2 class="text-lg font-bold text-red-600">Paiements à rembourser ({{ $aRembourser->count() }})</h2>
                <p class="mt-1 text-sm text-slate-500">Passagers débités sans billet émis. L'argent est sur le compte de l'agence : c'est elle qui rembourse.</p>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="tk-table">
                    <thead><tr><th>Date</th><th>Agence</th><th>Passager</th><th>Téléphone</th><th>Montant</th><th>Motif</th><th></th></tr></thead>
                    <tbody>
                        @foreach($aRembourser as $t)
                            <tr>
                                <td>{{ $t->created_at->format('d/m/Y H:i') }}</td>
                                <td>{{ $t->agence?->nom_agence }}</td>
                                <td>{{ $t->user?->name ?? '—' }}</td>
                                <td class="font-mono">{{ $t->telephone }}</td>
                                <td class="tabular-nums">{{ $fcfa($t->montant) }}</td>
                                <td class="text-sm text-slate-500">{{ $t->message }}</td>
                                <td class="text-right">
                                    <form method="POST" action="{{ route('admin.credit.rembourse', $t->reference) }}" onsubmit="return confirm('Confirmer que le passager a été remboursé ?')">@csrf
                                        <button class="tk-btn tk-btn-ghost text-xs">Marquer remboursé</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="tk-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="tk-table">
                <thead><tr><th>Agence</th><th>Compte MTN</th><th class="text-right">Solde</th><th></th></tr></thead>
                <tbody>
                    @forelse($agences as $a)
                        <tr>
                            <td class="font-semibold">{{ $a->nom_agence }} <span class="text-slate-400">· {{ $a->ville }}</span></td>
                            <td>
                                @if($a->compteMtn?->utilisable())
                                    <span class="tk-badge tk-badge-green">Actif</span>
                                @elseif($a->compteMtn)
                                    <span class="tk-badge tk-badge-orange">À vérifier</span>
                                @else
                                    <span class="tk-badge tk-badge-slate">Non configuré</span>
                                @endif
                            </td>
                            <td class="text-right tabular-nums">
                                <span class="{{ $a->credit_solde <= 0 ? 'text-red-600 font-bold' : ($a->credit_solde < $seuil ? 'text-amber-600 font-semibold' : '') }}">{{ $fcfa($a->credit_solde) }}</span>
                            </td>
                            <td class="text-right"><a class="tk-btn tk-btn-ghost text-xs" href="{{ route('admin.credit.agence', $a) }}">Gérer</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="tk-empty">Aucune agence.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

</x-layouts.admin>
