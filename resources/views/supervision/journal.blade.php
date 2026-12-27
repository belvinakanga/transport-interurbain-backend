{{-- Supervision — journal d'activité. --}}
<x-layouts.admin :header="'Supervision — journal'">
<div class="tk-page">

    @include('supervision._onglets', ['titre' => 'Journal d’activité', 'sousTitre' => 'Qui a fait quoi : connexions, trajets, ventes, paiements, agences, crédit. Les lignes ne sont jamais modifiées.'])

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
            <label class="tk-form-label" for="agence_id">Agence</label>
            <select id="agence_id" name="agence_id" class="tk-input w-full">
                <option value="">Toutes</option>
                @foreach($agences as $id => $nom)<option value="{{ $id }}" @selected($f['agence_id'] === $id)>{{ $nom }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="tk-form-label" for="sujet">Sujet</label>
            <select id="sujet" name="sujet" class="tk-input w-full">
                <option value="">Tous</option>
                @foreach($sujets as $k => $l)<option value="{{ $k }}" @selected(request('sujet') === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="tk-form-label" for="role">Rôle</label>
            <select id="role" name="role" class="tk-input w-full">
                <option value="">Tous</option>
                @foreach(['admin' => 'Administrateur', 'agent' => 'Agent', 'user' => 'Voyageur'] as $k => $l)<option value="{{ $k }}" @selected(request('role') === $k)>{{ $l }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="tk-form-label" for="q">Recherche</label>
            <input id="q" type="search" name="q" value="{{ $f['q'] }}" placeholder="Nom, e-mail, description…" class="tk-input w-full">
        </div>
        <div class="flex gap-2 md:col-span-3 xl:col-span-6">
            <button class="tk-btn tk-btn-navy"><i class="fa-solid fa-filter"></i> Filtrer</button>
            <a href="{{ route('admin.supervision.journal') }}" class="tk-btn tk-btn-ghost">Réinitialiser</a>
            <a href="{{ request()->fullUrlWithQuery(['format' => 'csv', 'page' => null]) }}" class="tk-btn tk-btn-ghost ml-auto"><i class="fa-solid fa-file-csv"></i> Exporter (CSV)</a>
        </div>
    </form>

    <div class="tk-card overflow-hidden">
        <div class="pt-3">@include('supervision._journal-lignes', ['journal' => $lignes])</div>
        <div class="p-4">{{ $lignes->links() }}</div>
    </div>

</div>
</x-layouts.admin>
