@extends('layouts.operator')

@section('content')
    <div class="w-full">
        <div class="w-full">
        <div class="mb-5 flex items-center gap-4">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-xl border border-[#8a45d2]/55 bg-[#25143e]/80 text-[#d6b1ff]" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-6"><rect x="3" y="5" width="15" height="16" rx="2"/><path d="M7 3v4M14 3v4M3 10h15M20 12v8m-4-4h8"/></svg>
            </span>
            <div class="min-w-0">
                <h1 class="text-2xl font-bold text-white">Kreiraj event</h1>
                <p class="mt-0.5 text-xs text-[#bcb4ca] sm:text-sm">Kreirajte event ručno ili pripremite uvoz mečeva iz Sportradara.</p>
            </div>
        </div>

        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-2" aria-label="Način kreiranja eventa">
                <button type="button" data-open-modal="admin-create-event-modal" class="rounded-lg border border-[#5b486e] px-4 py-2 text-sm font-semibold text-[#cfc3dc] hover:border-[#d5ff62] hover:text-white">Ručno kreiranje</button>
                <button type="button" data-open-modal="admin-import-event-modal" class="rounded-lg border border-[#5b486e] px-4 py-2 text-sm font-semibold text-[#cfc3dc] hover:border-[#d5ff62] hover:text-white">Uvoz iz Sportradara</button>
            </div>
            <form method="GET" action="{{ route('admin.events.create') }}" class="flex w-full gap-2 sm:w-auto">
                <input type="hidden" name="mode" value="{{ $mode }}">
                <label for="admin-event-search" class="sr-only">Pronađi event</label>
                <input id="admin-event-search" name="q" value="{{ $search }}" placeholder="Tim, liga ili ID" class="min-w-0 flex-1 rounded-lg border border-[#5b486e] bg-[#241b32] px-3 py-2 text-sm text-white placeholder:text-[#9f92ae] focus:border-[#b46af5] focus:outline-none sm:w-56">
                <button type="submit" class="rounded-lg border border-[#5b486e] px-4 py-2 text-sm font-semibold hover:border-[#d5ff62]">Traži</button>
            </form>
        </div>

        <dialog id="admin-create-event-modal" @if (old('event_form') === 'create' && $errors->any()) data-auto-open @endif class="event-modal m-auto max-h-[92vh] w-[min(96vw,960px)] max-w-none overflow-y-auto rounded-2xl border border-[#6b319c] bg-[#100c1a] p-0 text-white shadow-[0_28px_90px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/80" aria-labelledby="admin-create-event-heading">
            <div class="flex items-center justify-between gap-4 border-b border-white/10 px-5 py-4 sm:px-6">
                <h2 id="admin-create-event-heading" class="text-lg font-bold">Ručno kreiranje eventa</h2>
                <button type="button" data-close-modal aria-label="Zatvori" class="flex size-8 items-center justify-center rounded-lg border border-white/15 text-xl hover:bg-white/10">×</button>
            </div>
            <div class="p-4 sm:p-6">
                @include('admin-event-create-form')
            </div>
        </dialog>

        <dialog id="admin-import-event-modal" class="event-modal m-auto max-h-[92vh] w-[min(94vw,640px)] max-w-none overflow-y-auto rounded-2xl border border-[#6b319c] bg-[#100c1a] p-0 text-white shadow-[0_28px_90px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/80" aria-labelledby="sportradar-import-heading">
            <div class="flex items-center justify-between gap-4 border-b border-white/10 px-5 py-4 sm:px-6">
                <h2 id="sportradar-import-heading" class="text-lg font-bold">Uvoz mečeva iz Sportradara</h2>
                <button type="button" data-close-modal aria-label="Zatvori" class="flex size-8 items-center justify-center rounded-lg border border-white/15 text-xl hover:bg-white/10">×</button>
            </div>
            <div class="p-5 sm:p-6">
                <p class="mt-2 max-w-2xl text-sm leading-6 text-[#cfc3dc]">Ovde će se prikazivati mečevi za izbor i kreiranje eventa. Povezivanje ćemo završiti kada bude dostupan endpoint za raspored mečeva.</p>
                <button type="button" disabled class="mt-5 rounded-lg border border-[#5b486e] px-4 py-2 text-sm font-semibold text-[#9f92ae]">Učitaj mečeve</button>
            </div>
        </dialog>
        </div>

        @include('admin-events-assignment-list')
    </div>
@endsection
