@php
    $hasActiveFilters = filled($filters['from']) || filled($filters['to']) || filled($filters['team']);
@endphp

<section class="mb-5 rounded-2xl border border-white/10 bg-[#171120]/90 p-4 shadow-[0_12px_35px_rgba(0,0,0,0.25)] backdrop-blur-sm">
    <form method="GET" action="{{ route('operator.workspace', ['section' => 'events']) }}" class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-[1.15fr_1fr_1fr_auto]">
        <div class="min-w-0">
            <label for="filter-from" class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#b6adc4]">Period (UTC)</label>
            <div class="mt-2 flex items-center gap-3">
                <input type="date" id="filter-from" name="from" value="{{ $filters['from'] }}" class="h-10 min-w-0 flex-1 rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-xs text-white [color-scheme:dark] focus:border-[#d5ff62] focus:outline-none focus:ring-2 focus:ring-[#d5ff62]/20">
                <input type="date" id="filter-to" name="to" value="{{ $filters['to'] }}" aria-label="Kraj perioda" class="h-10 min-w-0 flex-1 rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-xs text-white [color-scheme:dark] focus:border-[#d5ff62] focus:outline-none focus:ring-2 focus:ring-[#d5ff62]/20">
            </div>
        </div>
        <div class="min-w-0">
            <label for="filter-team" class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#b6adc4]">Tim</label>
            <select id="filter-team" name="team" class="mt-2 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-xs text-white focus:border-[#d5ff62] focus:outline-none focus:ring-2 focus:ring-[#d5ff62]/20">
                <option value="">Svi timovi</option>
                @foreach ($teams as $team)
                    <option value="{{ $team }}" @selected($filters['team'] === $team)>{{ $team }}</option>
                @endforeach
            </select>
        </div>
        <div class="min-w-0">
            <label for="filter-sort" class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#b6adc4]">Sortiraj po</label>
            <select id="filter-sort" name="sort" class="mt-2 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-xs text-white focus:border-[#d5ff62] focus:outline-none focus:ring-2 focus:ring-[#d5ff62]/20">
                <option value="newest" @selected($filters['sort'] === 'newest')>Najnovije prvo</option>
                <option value="oldest" @selected($filters['sort'] === 'oldest')>Najstarije prvo</option>
                <option value="competition" @selected($filters['sort'] === 'competition')>Takmičenje (A–Š)</option>
            </select>
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" class="h-10 rounded-xl bg-[#d5ff62] px-6 text-xs font-bold text-[#171321] transition hover:bg-[#e2ff91] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d5ff62]">Primeni</button>
            @if ($hasActiveFilters)
                <a href="{{ route('operator.workspace', ['section' => 'events']) }}" title="Obriši filtere" aria-label="Obriši filtere" class="flex h-10 w-10 items-center justify-center rounded-xl border border-white/20 text-[#c8c0d4] transition hover:bg-white/10 hover:text-white">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </a>
            @endif
        </div>
    </form>
</section>
