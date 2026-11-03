@extends('layouts.operator')

@section('content')
    @switch($section)
        @case('events')
            <div class="mb-4 flex justify-end">
                <button type="button" data-open-modal="create-event-modal" class="inline-flex items-center gap-2 rounded-xl bg-[#d5ff62] px-5 py-2.5 text-sm font-bold text-[#171321] shadow-[0_6px_22px_rgba(213,255,98,0.16)] transition hover:bg-[#e2ff91] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#d5ff62] focus-visible:ring-offset-2 focus-visible:ring-offset-[#0b0515]"><span aria-hidden="true" class="text-lg leading-none">+</span> Kreiraj event</button>
            </div>
            @include('operator.events._filters')
            @include('operator.events._create')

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
            @break
        @case('clipers-combo')
            @include('operator.clips._filters')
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
            @break
        @case('storage-box')
            @include('operator.storage._index')
            @break
        @case('streams')
            @include('operator.streams._index')
            @break
        @case('profile')
            <section class="max-w-3xl rounded-2xl border border-slate-200 bg-white p-7 shadow-sm sm:p-9"><h2 class="text-xl font-semibold">Podaci o nalogu</h2><p class="mt-2 text-sm text-slate-500">Osnovne informacije povezane sa vašom prijavom.</p><dl class="mt-8 divide-y divide-slate-100"><div class="grid gap-1 py-4 sm:grid-cols-[160px_1fr]"><dt class="text-sm text-slate-500">Ime</dt><dd class="font-medium">{{ auth()->user()->name }}</dd></div><div class="grid gap-1 py-4 sm:grid-cols-[160px_1fr]"><dt class="text-sm text-slate-500">Email</dt><dd class="break-all font-medium">{{ auth()->user()->email }}</dd></div><div class="grid gap-1 py-4 sm:grid-cols-[160px_1fr]"><dt class="text-sm text-slate-500">Uloga</dt><dd class="font-medium">Operator</dd></div></dl></section>
            @break
        @case('settings')
            <section class="max-w-3xl rounded-2xl border border-slate-200 bg-white p-7 shadow-sm sm:p-9"><h2 class="text-xl font-semibold">Podešavanja</h2><p class="mt-3 max-w-xl text-sm leading-6 text-slate-500">Ovde će biti opcije za podešavanje radnog prostora. Trenutno nema podešavanja koja je potrebno promeniti.</p></section>
            @break
    @endswitch
@endsection
