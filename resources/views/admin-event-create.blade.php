@extends('layouts.operator')

@section('content')
    <div class="mx-auto w-full max-w-7xl">
        <div class="mx-auto max-w-4xl">
        <div class="mb-5 flex items-center gap-4">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-xl border border-[#8a45d2]/55 bg-[#25143e]/80 text-[#d6b1ff]" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-6"><rect x="3" y="5" width="15" height="16" rx="2"/><path d="M7 3v4M14 3v4M3 10h15M20 12v8m-4-4h8"/></svg>
            </span>
            <div class="min-w-0">
                <h1 class="text-2xl font-bold text-white">Kreiraj event</h1>
                <p class="mt-0.5 text-xs text-[#bcb4ca] sm:text-sm">Kreirajte event ručno ili pripremite uvoz mečeva iz Sportradara.</p>
            </div>
        </div>

        <nav class="mb-4 flex flex-wrap gap-2" aria-label="Način kreiranja eventa">
            <a href="{{ route('admin.events.create', ['mode' => 'manual']) }}" @if ($mode === 'manual') aria-current="page" @endif class="rounded-lg border px-4 py-2 text-sm font-semibold {{ $mode === 'manual' ? 'border-[#d5ff62] bg-[#d5ff62]/15 text-[#d5ff62]' : 'border-[#5b486e] text-[#cfc3dc] hover:text-white' }}">Ručno kreiranje</a>
            <a href="{{ route('admin.events.create', ['mode' => 'import']) }}" @if ($mode === 'import') aria-current="page" @endif class="rounded-lg border px-4 py-2 text-sm font-semibold {{ $mode === 'import' ? 'border-[#d5ff62] bg-[#d5ff62]/15 text-[#d5ff62]' : 'border-[#5b486e] text-[#cfc3dc] hover:text-white' }}">Uvoz iz Sportradara</a>
        </nav>

        @if ($mode === 'manual')
            @include('admin-event-create-form')
        @else
            <section class="rounded-2xl border border-[#6b319c] bg-[#160e26]/95 p-6 text-white shadow-xl" aria-labelledby="sportradar-import-heading">
                <h2 id="sportradar-import-heading" class="text-lg font-bold">Uvoz mečeva iz Sportradara</h2>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-[#cfc3dc]">Ovde će se prikazivati mečevi za izbor i kreiranje eventa. Povezivanje ćemo završiti kada bude dostupan endpoint za raspored mečeva.</p>
                <button type="button" disabled class="mt-5 rounded-lg border border-[#5b486e] px-4 py-2 text-sm font-semibold text-[#9f92ae]">Učitaj mečeve</button>
            </section>
        @endif
        </div>

        @include('admin-events-assignment-list')
    </div>
@endsection
