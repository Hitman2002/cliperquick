<div data-events-list data-events-version="{{ $eventsVersion }}">
    @if ($events->isEmpty())
        <section class="flex min-h-[380px] flex-col items-center justify-center rounded-2xl border border-white/10 bg-[#140f21]/90 p-8 text-center shadow-xl">
            <div class="mb-5 flex h-16 w-16 items-center justify-center rounded-2xl bg-[#d5ff62]/10 text-3xl text-[#d5ff62]" aria-hidden="true">◫</div>
            @if (array_filter($filters, fn ($value, $key) => $key !== 'sort' && filled($value), ARRAY_FILTER_USE_BOTH))
                <h2 class="text-xl font-semibold">Nema događaja za izabrane filtere</h2>
                <p class="mt-2 max-w-sm text-sm leading-6 text-[#bdb5cf]">Pokušajte da promenite period, tim ili obrišete filtere.</p>
            @else
                <h2 class="text-xl font-semibold">Još nema događaja</h2>
                <p class="mt-2 max-w-sm text-sm leading-6 text-[#bdb5cf]">Kada događaji budu dodati, ovde ćete moći da ih pregledate i pratite.</p>
            @endif
        </section>
    @else
        <div class="grid grid-cols-[repeat(auto-fill,minmax(260px,270px))] gap-5">
            @foreach ($events as $event)
                <x-event-card :event="$event" theme="neon" />
                @include('operator.events._create', ['editingEvent' => $event])
            @endforeach
        </div>

        <div class="mt-8">
            {{ $events->links() }}
        </div>
    @endif
</div>
