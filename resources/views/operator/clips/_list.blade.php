<div data-clips-list data-clips-version="{{ $clipsVersion }}">
    <nav aria-label="Pregled klipova po statusu meča" class="mb-5 flex flex-wrap gap-2">
        <a href="{{ route('operator.workspace', array_merge(['section' => 'clipers-combo'], request()->except('group', 'shown', 'page', 'clip'))) }}" @if ($group === 'active') aria-current="page" @endif class="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 py-2 text-sm font-semibold transition {{ $group === 'active' ? 'border-[#d5ff62] bg-[#d5ff62]/15 text-[#d5ff62]' : 'border-white/15 bg-[#171120] text-[#c8c0d4] hover:border-white/40 hover:text-white' }}">Aktuelno</a>
        <a href="{{ route('operator.workspace', array_merge(['section' => 'clipers-combo'], request()->except('group', 'shown', 'page', 'clip'), ['group' => 'finished'])) }}" @if ($group === 'finished') aria-current="page" @endif class="inline-flex min-h-11 items-center gap-2 rounded-xl border px-4 py-2 text-sm font-semibold transition {{ $group === 'finished' ? 'border-[#d5ff62] bg-[#d5ff62]/15 text-[#d5ff62]' : 'border-white/15 bg-[#171120] text-[#c8c0d4] hover:border-white/40 hover:text-white' }}">Završeni mečevi <span class="rounded-md bg-white/10 px-2 py-0.5 text-xs">{{ $finishedClipsCount }}</span></a>
    </nav>
    <h2 class="sr-only">Klipovi za obradu: {{ $clips->total() }}</h2>
    @if ($clips->isEmpty())
        <section class="flex min-h-[380px] flex-col items-center justify-center rounded-2xl border border-white/10 bg-[#140f21]/90 p-8 text-center shadow-xl">
            <div class="mb-5 flex h-16 w-16 items-center justify-center rounded-2xl bg-[#d5ff62]/10 text-3xl text-[#d5ff62]" aria-hidden="true">▦</div>
            @if (array_filter($filters, fn ($value) => filled($value)))
                <h2 class="text-xl font-semibold">Nema klipova za izabrane filtere</h2>
                <p class="mt-2 max-w-sm text-sm leading-6 text-[#bcb4ca]">Pokušajte da promenite pretragu, tip, tim ili ocenu.</p>
            @elseif ($group === 'finished')
                <h2 class="text-xl font-semibold">Nema klipova iz završenih mečeva</h2>
                <p class="mt-2 max-w-sm text-sm leading-6 text-[#bcb4ca]">Klipovi će se ovde pojaviti kada se meč završi.</p>
            @else
                <h2 class="text-xl font-semibold">Trenutno nema klipova za obradu</h2>
                <p class="mt-2 max-w-sm text-sm leading-6 text-[#bcb4ca]">Klipovi iz završenih mečeva nalaze se u susednoj kartici.</p>
            @endif
        </section>
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($clips as $clip)
                <x-clip-card :clip="$clip" />
            @endforeach
        </div>

        <div class="mt-8 flex flex-col items-center gap-3 text-center">
            <p class="text-sm text-[#bcb4ca]">Prikazano {{ $clips->count() }} od {{ $clips->total() }} klipova</p>
            @if ($clips->hasMorePages())
                <a data-clips-load-more href="{{ route('operator.workspace', array_merge(['section' => 'clipers-combo'], request()->except('page', 'clip'), ['shown' => $clips->count() + 12])) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-[#d5ff62]/60 bg-[#d5ff62]/10 px-6 text-sm font-bold text-[#d5ff62] transition hover:bg-[#d5ff62] hover:text-[#171321] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d5ff62]">Učitaj još</a>
            @endif
        </div>
    @endif
    @if ($requestedClip && ! $clips->getCollection()->contains('id', $requestedClip->id))
        @include('operator.clips._modal', ['clip' => $requestedClip])
    @endif
</div>
