@extends('layouts.operator')

@section('content')
    <div class="mx-auto w-full max-w-4xl">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold text-white sm:text-3xl">Kreiraj event</h1>
                <p class="mt-1 text-sm text-[#bcb4ca]">Unesite podatke o događaju i izaberite video izvore. Datum i vreme su u UTC zoni.</p>
            </div>
            <a href="{{ route('operator.workspace', ['section' => 'events']) }}" class="inline-flex items-center rounded-xl border border-white/20 px-4 py-2.5 text-sm font-semibold text-white transition hover:border-[#d5ff62] hover:text-[#d5ff62]">Svi eventi</a>
        </div>

        <section class="overflow-hidden rounded-2xl border border-[#4d3d63] bg-[#100c1a]/95 shadow-[0_18px_48px_rgba(0,0,0,0.35)]" aria-label="Novi event">
            @include('operator.events._form')
        </section>
    </div>
@endsection
