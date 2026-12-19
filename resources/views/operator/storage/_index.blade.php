<section class="mb-7 rounded-2xl border border-white/10 bg-[#171120]/90 p-5 shadow-[0_12px_35px_rgba(0,0,0,0.25)] backdrop-blur-sm" aria-label="Filteri Storage Box">
    <form method="GET" action="{{ route('operator.workspace', ['section' => 'storage-box']) }}" class="grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-[1fr_1fr_1.3fr_1.3fr_auto_auto]">
        <label class="text-xs font-semibold text-[#c5b7d8]">Od datuma<input type="date" name="from" value="{{ $filters['from'] }}" class="mt-1.5 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-sm text-white focus:border-[#c8ff45] focus:outline-none"></label>
        <label class="text-xs font-semibold text-[#c5b7d8]">Do datuma<input type="date" name="to" value="{{ $filters['to'] }}" class="mt-1.5 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-sm text-white focus:border-[#c8ff45] focus:outline-none"></label>
        <label class="text-xs font-semibold text-[#c5b7d8]">Tim<select name="team" class="mt-1.5 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-sm text-white focus:border-[#c8ff45] focus:outline-none"><option value="">Svi timovi</option>@foreach ($teams as $team)<option value="{{ $team }}" @selected($filters['team'] === $team)>{{ $team }}</option>@endforeach</select></label>
        <label class="text-xs font-semibold text-[#c5b7d8]">Sortiraj po<select name="sort" class="mt-1.5 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-sm text-white focus:border-[#c8ff45] focus:outline-none"><option value="newest" @selected($filters['sort'] === 'newest')>Najnoviji prvo</option><option value="oldest" @selected($filters['sort'] === 'oldest')>Najstariji prvo</option><option value="competition" @selected($filters['sort'] === 'competition')>Takmičenje</option></select></label>
        <button type="submit" class="h-10 rounded-xl bg-[#c8ff45] px-5 text-sm font-bold text-[#171321] transition hover:bg-[#dcff84]">Primeni</button>
        <a href="{{ route('operator.workspace', ['section' => 'storage-box']) }}" class="flex h-10 items-center justify-center rounded-xl border border-white/20 px-4 text-sm font-semibold text-white transition hover:bg-white/10">Očisti</a>
    </form>
</section>

@fragment('storage-list')
<div data-storage-list data-storage-version="{{ $storageVersion }}">
@if ($events->isEmpty())
    <section class="flex min-h-72 flex-col items-center justify-center rounded-2xl border border-white/10 bg-[#140f21]/90 p-8 text-center">
        <h2 class="text-lg font-bold text-white">Nema odobrenih klipova za ovaj izbor</h2>
        <p class="mt-2 text-sm text-[#bcb4ca]">Kada odobrite klip u ClipersCombo ili iz live prenosa, njegov event će se pojaviti ovde.</p>
    </section>
@else
    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        @foreach ($events as $event)
            <article class="group flex min-w-0 flex-col overflow-hidden rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 shadow-[0_10px_28px_rgba(0,0,0,0.35)] transition hover:-translate-y-0.5 hover:border-[#c8ff45] hover:shadow-[0_0_24px_rgba(200,255,69,0.15)]">
                <x-event-poster :event="$event" theme="neon" :cached-images="true" />
                <div class="flex flex-1 flex-col gap-2 border-t border-white/10 p-4">
                    <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#c8ff45]">{{ $event->competition }}</p>
                    <h2 class="truncate text-sm font-bold text-white" title="{{ $event->home_team }} – {{ $event->away_team }}">{{ $event->home_team }} – {{ $event->away_team }}</h2>
                    <div class="flex items-center justify-between gap-2 text-xs text-[#bcb4ca]"><span>{{ $event->kickoff_at->copy()->utc()->format('d.m.Y. H:i') }} UTC</span><span>{{ $event->approved_clips_count }} {{ $event->approved_clips_count === 1 ? 'klip' : ($event->approved_clips_count < 5 ? 'klipa' : 'klipova') }}</span></div>
                    <a href="{{ route('operator.storage.show', $event) }}" class="mt-auto inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-[#c8ff45] text-sm font-bold text-[#171321] transition hover:bg-[#dcff84]">Otvori event <span aria-hidden="true">→</span></a>
                </div>
            </article>
        @endforeach
    </div>
    <div class="mt-8 flex flex-col items-center gap-3 text-center">
        <p class="text-sm text-[#bcb4ca]">Prikazano {{ $events->count() }} od {{ $events->total() }} događaja</p>
        @if ($events->hasMorePages())
            <a data-storage-load-more href="{{ route('operator.workspace', array_merge(['section' => 'storage-box'], request()->except('page'), ['shown' => $events->count() + 12])) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-[#d5ff62]/60 bg-[#d5ff62]/10 px-6 text-sm font-bold text-[#d5ff62] transition hover:bg-[#d5ff62] hover:text-[#171321] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d5ff62]">Učitaj još</a>
        @endif
    </div>
@endif
</div>
@endfragment
