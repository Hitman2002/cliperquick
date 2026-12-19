@extends('layouts.operator')

@section('content')
    <div class="mx-auto max-w-[1900px] space-y-5 text-white" data-channel-monitoring>
        <header class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 px-5 py-4 shadow-[0_12px_35px_rgba(0,0,0,0.35)]">
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.2em] text-[#c8ff45]">Clipper Quick / Media Engine</p>
                <h1 class="mt-1 text-xl font-bold tracking-tight sm:text-2xl">Live Monitoring Center</h1>
                <p class="mt-1 text-xs text-[#bcb4ca]">Read-only pregled · {{ count($channels) }} / 10 kanala</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                @if ($mode === 'mock')
                    <span class="rounded-full border border-amber-400/40 bg-amber-400/10 px-3 py-1.5 font-bold uppercase tracking-wide text-amber-200">Sintetički mock podaci</span>
                @endif
                <a href="{{ route('operator.live-monitoring-center') }}" class="rounded-lg border border-[#c8ff45]/50 bg-[#c8ff45]/10 px-3 py-2 font-semibold text-[#d5ff62] hover:bg-[#c8ff45]/20 focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Osveži stanje</a>
            </div>
        </header>

        @if ($mode === 'disabled')
            <section class="rounded-2xl border border-white/15 bg-[#120d1c]/95 px-6 py-16 text-center" role="status">
                <h2 class="text-lg font-bold">Monitoring je isključen</h2>
                <p class="mt-2 text-sm text-[#bcb4ca]">Media Engine nije omogućen u ovom okruženju.</p>
            </section>
        @elseif ($mode === 'unavailable')
            <section class="rounded-2xl border border-rose-400/30 bg-[#120d1c]/95 px-6 py-16 text-center" role="alert">
                <h2 class="text-lg font-bold text-rose-200">Servis trenutno nije dostupan</h2>
                <p class="mt-2 text-sm text-[#bcb4ca]">Status kanala nije potvrđen. Pokušajte ponovo kasnije.</p>
            </section>
        @elseif ($channels === [])
            <section class="rounded-2xl border border-dashed border-[#5a466e] bg-[#120d1c]/95 px-6 py-16 text-center" role="status">
                <h2 class="text-lg font-bold">Nema dostupnih kanala</h2>
                <p class="mt-2 text-sm text-[#bcb4ca]">Nijedan kanal nije aktivno rezervisan za vaše dodeljene prenose.</p>
            </section>
        @else
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5" aria-label="Dozvoljeni kanali">
                @foreach ($channels as $channel)
                    <x-live-monitoring-channel :channel="$channel" />
                @endforeach
            </div>
        @endif
    </div>
@endsection
