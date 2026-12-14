@extends('layouts.operator')

@section('content')
    @switch($section)
        @case('live-monitoring')
            @include('operator.live-monitoring')
            @break
        @case('events')
            @if (auth()->user()->allowed_event_id === null && auth()->user()->role !== 'admin')
            <div class="mb-4 flex justify-end">
                <button type="button" data-open-modal="create-event-modal" class="inline-flex items-center gap-2 rounded-xl bg-[#d5ff62] px-5 py-2.5 text-sm font-bold text-[#171321] shadow-[0_6px_22px_rgba(213,255,98,0.16)] transition hover:bg-[#e2ff91] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#d5ff62] focus-visible:ring-offset-2 focus-visible:ring-offset-[#0b0515]"><span aria-hidden="true" class="text-lg leading-none">+</span> Kreiraj event</button>
            </div>
            @endif
            @include('operator.events._filters')
            @if (auth()->user()->allowed_event_id === null && auth()->user()->role !== 'admin')
            @include('operator.events._create')
            @endif

            @fragment('events-list')
                @include('operator.events._list')
            @endfragment
            @break
        @case('clipers-combo')
            @include('operator.clips._filters')
            @fragment('clips-list')
                @include('operator.clips._list')
            @endfragment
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
                        <dd><span class="inline-flex rounded-lg border border-[#c8ff45]/25 bg-[#c8ff45]/10 px-2.5 py-1 text-sm font-semibold text-[#d5ff62]">{{ auth()->user()->roleLabel() }}</span></dd>
                    </div>
                </dl>
            </section>
            @break
        @case('settings')
            @include('operator._mimir-test-mode')
            @break
    @endswitch
@endsection
