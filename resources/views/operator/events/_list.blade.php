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
        <div class="flex w-full flex-wrap justify-center gap-5">
            @foreach ($events as $event)
                <div class="w-full min-w-0 sm:w-[calc((100%-20px)/2)] lg:w-[calc((100%-40px)/3)] xl:w-[calc((100%-60px)/4)]">
                    <x-event-card :event="$event" theme="neon" />
                </div>
                @if (old('event_form') === 'edit-'.$event->id && $errors->any())
                    @include('operator.events._create', ['editingEvent' => $event])
                @endif
            @endforeach
        </div>

        <div class="mt-8 flex flex-col items-center gap-3 text-center">
            <p class="text-sm text-[#bcb4ca]">Prikazano {{ $events->count() }} od {{ $events->total() }} događaja</p>
            @if ($events->hasMorePages())
                <a data-events-load-more href="{{ route('operator.workspace', array_merge(['section' => 'events'], request()->except('page'), ['shown' => $events->count() + 12])) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-[#d5ff62]/60 bg-[#d5ff62]/10 px-6 text-sm font-bold text-[#d5ff62] transition hover:bg-[#d5ff62] hover:text-[#171321] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d5ff62]">Učitaj još</a>
            @endif
        </div>
    @endif
</div>
