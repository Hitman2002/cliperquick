<div data-clips-list data-clips-version="{{ $clipsVersion }}">
    <h2 class="sr-only">Klipovi za obradu: {{ $clips->total() }}</h2>
    @if ($clips->isEmpty())
        <section class="flex min-h-[380px] flex-col items-center justify-center rounded-2xl border border-white/10 bg-[#140f21]/90 p-8 text-center shadow-xl">
            <div class="mb-5 flex h-16 w-16 items-center justify-center rounded-2xl bg-[#d5ff62]/10 text-3xl text-[#d5ff62]" aria-hidden="true">▦</div>
            @if (array_filter($filters, fn ($value) => filled($value)))
                <h2 class="text-xl font-semibold">Nema klipova za izabrane filtere</h2>
                <p class="mt-2 max-w-sm text-sm leading-6 text-[#bcb4ca]">Pokušajte da promenite pretragu, tip, tim ili ocenu.</p>
            @else
                <h2 class="text-xl font-semibold">Još nema klipova</h2>
                <p class="mt-2 max-w-sm text-sm leading-6 text-[#bcb4ca]">Kada se izdvoje highlight momenti iz mečeva, ovde ćete moći da ih pregledate i obradite.</p>
            @endif
        </section>
    @else
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
            @foreach ($clips as $clip)
                <x-clip-card :clip="$clip" />
            @endforeach
        </div>

        <div class="mt-8">
            {{ $clips->links() }}
        </div>
    @endif
    @if ($requestedClip && ! $clips->getCollection()->contains('id', $requestedClip->id))
        @include('operator.clips._modal', ['clip' => $requestedClip])
    @endif
</div>
