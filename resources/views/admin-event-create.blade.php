@extends('layouts.operator')

@section('content')
    <div class="mx-auto w-full max-w-4xl">
        <div class="mb-5 flex items-center gap-4">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-xl border border-[#8a45d2]/55 bg-[#25143e]/80 text-[#d6b1ff]" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-6"><rect x="3" y="5" width="15" height="16" rx="2"/><path d="M7 3v4M14 3v4M3 10h15M20 12v8m-4-4h8"/></svg>
            </span>
            <div class="min-w-0">
                <h1 class="text-2xl font-bold text-white">Kreiraj event</h1>
                <p class="mt-0.5 text-xs text-[#bcb4ca] sm:text-sm">Unesite podatke o događaju i izaberite video izvore. Datum i vreme su u UTC zoni.</p>
            </div>
        </div>

        @include('admin-event-create-form')
    </div>
@endsection
