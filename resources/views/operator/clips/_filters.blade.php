@php
    $hasActiveFilters = filled($filters['search']) || filled($filters['type']) || filled($filters['team']) || filled($filters['rating']);
@endphp

<section class="mb-9 rounded-2xl border border-white/10 bg-[#171120]/90 p-4 shadow-[0_12px_35px_rgba(0,0,0,0.25)] backdrop-blur-sm">
    <form method="GET" action="{{ route('operator.workspace', ['section' => 'clipers-combo']) }}" class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-[1.1fr_1fr_1fr_1fr_auto]">
        <input type="hidden" name="group" value="{{ $group }}">
        <div class="min-w-0">
            <label for="filter-search" class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#b6adc4]">Pretraga</label>
            <div class="relative mt-2">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#b6adc4]" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg>
                <input type="search" id="filter-search" name="search" value="{{ $filters['search'] }}" placeholder="Pretraži klipove..." class="h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] pl-10 pr-3 text-xs text-white outline-none placeholder:text-[#aaa2b8] focus:border-[#d5ff62] focus:ring-2 focus:ring-[#d5ff62]/20">
            </div>
        </div>
        <div class="min-w-0">
            <label for="filter-type" class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#b6adc4]">Tip</label>
            <select id="filter-type" name="type" class="mt-2 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-xs text-white focus:border-[#d5ff62] focus:outline-none focus:ring-2 focus:ring-[#d5ff62]/20">
                <option value="">Svi tipovi</option>
                @foreach ($types as $type)
                    <option value="{{ $type->value }}" @selected($filters['type'] === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>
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
            <label for="filter-rating" class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#b6adc4]">Ocena</label>
            <select id="filter-rating" name="rating" class="mt-2 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-xs text-white focus:border-[#d5ff62] focus:outline-none focus:ring-2 focus:ring-[#d5ff62]/20">
                <option value="">Sve</option>
                @for ($i = 10; $i >= 1; $i--)
                    <option value="{{ $i }}" @selected((int) $filters['rating'] === $i)>{{ $i }}+ ★</option>
                @endfor
            </select>
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" class="h-10 rounded-xl bg-[#d5ff62] px-6 text-xs font-bold text-[#171321] transition hover:bg-[#e2ff91] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d5ff62]">Primeni</button>
            @if ($hasActiveFilters)
                <a href="{{ route('operator.workspace', ['section' => 'clipers-combo']) }}" title="Obriši filtere" aria-label="Obriši filtere" class="flex h-10 w-10 items-center justify-center rounded-xl border border-white/20 text-[#c8c0d4] transition hover:bg-white/10 hover:text-white"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4"><path d="M18 6 6 18M6 6l12 12"/></svg></a>
            @endif
        </div>
    </form>
</section>
