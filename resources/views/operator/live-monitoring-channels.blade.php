@extends('layouts.operator')

@section('content')
    <div class="mx-auto max-w-[1900px] space-y-5 text-white" data-channel-monitoring>
        <header class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 px-5 py-4 shadow-[0_12px_35px_rgba(0,0,0,0.35)]">
            <div class="min-w-0">
                <p class="text-[10px] font-bold uppercase tracking-[0.2em] text-[#c8ff45]">Clipper Quick / Live Monitoring</p>
                <h1 class="mt-1 text-xl font-bold tracking-tight sm:text-2xl">Media Engine kanali</h1>
                <p class="mt-1 text-xs text-[#bcb4ca]">Read-only pregled · {{ count($channels) }} / 10 kanala</p>
            </div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                @if ($mode === 'mock')
                    <span class="rounded-full border border-amber-400/40 bg-amber-400/10 px-3 py-1.5 font-bold uppercase tracking-wide text-amber-200">Sintetički mock podaci</span>
                @endif
                <a href="{{ route('operator.workspace', ['section' => 'live-monitoring']) }}" class="rounded-lg border border-white/20 px-3 py-2 font-semibold text-[#e6deef] hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Postojeći 4-stream prikaz</a>
                <a href="{{ route('operator.live-monitoring.channels') }}" class="rounded-lg border border-[#c8ff45]/50 bg-[#c8ff45]/10 px-3 py-2 font-semibold text-[#d5ff62] hover:bg-[#c8ff45]/20 focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Osveži stanje</a>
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
                    <article class="min-w-0 overflow-hidden rounded-xl border border-[#4d3d63] bg-[#120d1c]/95 shadow-[0_10px_30px_rgba(0,0,0,0.35)]" aria-label="{{ $channel['channel_name'] }}">
                        <div class="relative flex aspect-video items-center justify-center border-b border-white/10 bg-[#08060d]">
                            <span class="pointer-events-none absolute inset-3 rounded border border-white/5" aria-hidden="true"></span>
                            <div class="text-center">
                                <span class="text-3xl text-[#6f597d]" aria-hidden="true">◉</span>
                                <p class="mt-1 text-xs font-semibold text-[#a99abb]">Video nije povezan</p>
                            </div>
                            <span class="absolute left-2 top-2 rounded bg-amber-400/15 px-2 py-1 text-[10px] font-bold uppercase tracking-wide text-amber-200">Mock</span>
                        </div>
                        <div class="space-y-3 p-3">
                            <div class="flex items-center justify-between gap-2">
                                <h2 class="truncate text-sm font-bold" title="{{ $channel['channel_name'] }}">{{ $channel['channel_name'] }}</h2>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase {{ $channel['signal'] === 'online' ? 'bg-emerald-400/15 text-emerald-300' : ($channel['signal'] === 'error' ? 'bg-rose-400/15 text-rose-300' : 'bg-amber-400/15 text-amber-200') }}">{{ $channel['signal'] }}</span>
                            </div>
                            <div class="min-h-11">
                                @if ($channel['event'])
                                    <p class="truncate text-xs font-semibold" title="{{ $channel['event']['home_team'] }} — {{ $channel['event']['away_team'] }}">{{ $channel['event']['home_team'] }} — {{ $channel['event']['away_team'] }}</p>
                                    <p class="mt-1 truncate text-[11px] text-[#bcb4ca]">{{ $channel['event']['sport'] }} · {{ $channel['event']['competition'] }}</p>
                                @else
                                    <p class="text-xs text-[#bcb4ca]">Kanal nije rezervisan</p>
                                @endif
                            </div>
                            <div class="grid grid-cols-3 gap-1 border-t border-white/10 pt-3 text-[10px]">
                                <div><p class="text-[#a99abb]">Snimanje</p><p class="mt-1 truncate font-bold text-white" title="{{ $channel['recording'] }}">{{ $channel['recording'] }}</p></div>
                                <div><p class="text-[#a99abb]">Proxy Live</p><p class="mt-1 font-bold {{ $channel['proxy_live'] ? 'text-emerald-300' : 'text-[#bcb4ca]' }}">{{ $channel['proxy_live'] ? 'Dostupan' : 'Nedostupan' }}</p></div>
                                <div><p class="text-[#a99abb]">Proxy DVR</p><p class="mt-1 font-bold {{ $channel['proxy_dvr'] ? 'text-emerald-300' : 'text-[#bcb4ca]' }}">{{ $channel['proxy_dvr'] ? 'Dostupan' : 'Nedostupan' }}</p></div>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
@endsection
