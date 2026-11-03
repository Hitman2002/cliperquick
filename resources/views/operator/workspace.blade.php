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
            <section class="relative max-w-3xl overflow-hidden rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 text-white shadow-[0_18px_48px_rgba(0,0,0,0.35)]" aria-labelledby="profile-heading">
                <div class="pointer-events-none absolute -right-20 -top-24 h-56 w-80 rounded-full bg-[#6b2dcc]/20 blur-3xl" aria-hidden="true"></div>
                <div class="relative flex items-center gap-4 border-b border-white/10 px-6 py-6 sm:px-8">
                    <span class="flex size-12 shrink-0 items-center justify-center rounded-xl border border-[#c8ff45]/25 bg-[#c8ff45]/10 text-[#c8ff45]" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-6"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                    </span>
                    <div class="min-w-0">
                        <h1 id="profile-heading" class="text-xl font-bold">Podaci o nalogu</h1>
                        <p class="mt-1 text-sm text-[#bcb4ca]">Osnovne informacije povezane sa vašom prijavom.</p>
                    </div>
                </div>
                <dl class="relative divide-y divide-white/10 px-6 py-3 sm:px-8">
                    <div class="grid gap-1 py-5 sm:grid-cols-[160px_minmax(0,1fr)] sm:items-center">
                        <dt class="text-sm text-[#bcb4ca]">Ime</dt>
                        <dd class="min-w-0 font-semibold text-white">{{ auth()->user()->name }}</dd>
                    </div>
                    <div class="grid gap-1 py-5 sm:grid-cols-[160px_minmax(0,1fr)] sm:items-center">
                        <dt class="text-sm text-[#bcb4ca]">Email</dt>
                        <dd class="min-w-0 break-all font-semibold text-white">{{ auth()->user()->email }}</dd>
                    </div>
                    <div class="grid gap-1 py-5 sm:grid-cols-[160px_minmax(0,1fr)] sm:items-center">
                        <dt class="text-sm text-[#bcb4ca]">Uloga</dt>
                        <dd><span class="inline-flex rounded-lg border border-[#c8ff45]/25 bg-[#c8ff45]/10 px-2.5 py-1 text-sm font-semibold text-[#d5ff62]">Operator</span></dd>
                    </div>
                </dl>
            </section>
            @break
        @case('settings')
            <section class="max-w-3xl rounded-2xl border border-slate-200 bg-white p-7 shadow-sm sm:p-9"><h2 class="text-xl font-semibold">Podešavanja</h2><p class="mt-3 max-w-xl text-sm leading-6 text-slate-500">Ovde će biti opcije za podešavanje radnog prostora. Trenutno nema podešavanja koja je potrebno promeniti.</p></section>
            @break
    @endswitch
@endsection
