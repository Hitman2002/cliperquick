@extends('layouts.operator')

@section('content')
    <div class="mx-auto w-full max-w-[1500px] space-y-6 pb-10 text-white" data-media-channel-management>
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#c8ff45]">Media Engine · administratorski pregled</p>
                <h1 class="mt-2 text-3xl font-black tracking-tight sm:text-4xl">Media kanali</h1>
                <p class="mt-2 max-w-2xl text-sm text-[#bcb4ca]">Stanje signala, rezervacija i snimanja. Podaci označeni kao mock su sintetički.</p>
            </div>
            <span class="rounded-full border border-[#c8ff45]/40 bg-[#c8ff45]/10 px-4 py-2 text-xs font-bold uppercase tracking-widest text-[#d5ff62]">Mock podaci</span>
        </header>

        @if ($state === 'disabled')
            <section role="status" class="rounded-2xl border border-amber-400/30 bg-[#211b26] p-8">
                <h2 class="text-xl font-bold text-amber-200">Media Engine je isključen</h2>
                <p class="mt-2 text-sm text-[#c7bdce]">Pregled kanala nije dostupan dok je driver disabled.</p>
            </section>
        @elseif ($state === 'unavailable')
            <section role="alert" class="rounded-2xl border border-rose-400/30 bg-[#241623] p-8">
                <h2 class="text-xl font-bold text-rose-200">Media Engine nije dostupan</h2>
                <p class="mt-2 text-sm text-[#c7bdce]">Trenutno stanje kanala nije potvrđeno. Pokušajte ponovo kasnije.</p>
            </section>
        @elseif ($state === 'unsupported')
            <section role="alert" class="rounded-2xl border border-rose-400/30 bg-[#241623] p-8">
                <h2 class="text-xl font-bold text-rose-200">Nepodržana Media Engine konfiguracija</h2>
                <p class="mt-2 text-sm text-[#c7bdce]">Pregled kanala nije dostupan za izabrani driver.</p>
            </section>
        @elseif ($state === 'mock-unavailable')
            <section role="alert" class="rounded-2xl border border-rose-400/30 bg-[#241623] p-8">
                <h2 class="text-xl font-bold text-rose-200">Mock režim nije dostupan</h2>
                <p class="mt-2 text-sm text-[#c7bdce]">Mock podaci mogu se prikazati samo u lokalnom ili testnom okruženju.</p>
            </section>
        @else
            <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(19rem,25rem)]">
                <section aria-labelledby="channels-heading" class="min-w-0">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 id="channels-heading" class="text-lg font-bold">Kanali <span class="text-[#c8ff45]">({{ count($channels) }})</span></h2>
                        <span class="text-xs text-[#bcb4ca]">Samo pregled · bez upravljačkih komandi</span>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3">
                        @forelse ($channels as $channel)
                            @php($event = $events->get($channel['event_id']))
                            <a href="{{ route('admin.media-channels.show', ['channelId' => $channel['id']]) }}" class="group min-w-0 rounded-2xl border p-4 transition hover:border-[#c8ff45]/70 hover:bg-[#241a31] focus-visible:outline-2 focus-visible:outline-[#c8ff45] {{ ($selected['id'] ?? null) === $channel['id'] ? 'border-[#c8ff45] bg-[#241a31]' : 'border-[#4d3d63] bg-[#120d1c]/95' }}" @if(($selected['id'] ?? null) === $channel['id']) aria-current="page" @endif>
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <h3 class="truncate text-base font-bold">{{ $channel['name'] }}</h3>
                                        <p class="mt-1 font-mono text-xs text-[#aa9db9]">{{ $channel['id'] }}</p>
                                    </div>
                                    <span class="rounded-full px-2.5 py-1 text-[11px] font-bold uppercase {{ $channel['signal_state'] === 'online' ? 'bg-emerald-400/15 text-emerald-300' : ($channel['signal_state'] === 'error' ? 'bg-rose-400/15 text-rose-300' : 'bg-amber-400/15 text-amber-200') }}">{{ $channel['signal_state'] }}</span>
                                </div>
                                <div class="mt-5 grid grid-cols-2 gap-3 border-t border-white/10 pt-4 text-xs">
                                    <div><span class="block text-[#a99abb]">Rezervacija</span><strong class="mt-1 block font-semibold text-white">{{ $channel['reservation_state'] }}</strong></div>
                                    <div><span class="block text-[#a99abb]">Snimanje</span><strong class="mt-1 block font-semibold text-white">{{ $channel['recording_state'] }}</strong></div>
                                </div>
                                <p class="mt-4 truncate text-xs text-[#d5ccdf]">{{ $event ? $event->home_team.' — '.$event->away_team : 'Nema povezane utakmice' }}</p>
                            </a>
                        @empty
                            <div role="status" class="rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 p-6 text-sm text-[#d5ccdf] sm:col-span-2 2xl:col-span-3">Trenutno nema kanala za prikaz.</div>
                        @endforelse
                    </div>
                </section>

                <aside aria-labelledby="channel-detail-heading" class="min-w-0 rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 p-5 xl:sticky xl:top-6 xl:self-start">
                    @if ($selected)
                        @php($event = $events->get($selected['event_id']))
                        <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#c8ff45]">Detalji kanala · mock</p>
                        <h2 id="channel-detail-heading" class="mt-2 text-2xl font-bold">{{ $selected['name'] }}</h2>
                        <p class="mt-1 font-mono text-xs text-[#aa9db9]">{{ $selected['id'] }}</p>

                        <dl class="mt-6 divide-y divide-white/10 text-sm">
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Signal</dt><dd class="text-right font-semibold">{{ $selected['signal_state'] }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Rezervacija</dt><dd class="text-right font-semibold">{{ $selected['reservation_state'] }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Utakmica</dt><dd class="text-right font-semibold">{{ $event ? $event->home_team.' — '.$event->away_team : 'Nije dodeljena' }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Sport</dt><dd class="text-right">{{ $event ? $event->sport->label() : 'Nije dostupno' }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Takmičenje</dt><dd class="text-right">{{ $event?->competition ?? 'Nije dostupno' }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Snimanje</dt><dd class="text-right">{{ $selected['recording_state'] }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Recording session</dt><dd class="break-all text-right font-mono text-xs">{{ $selected['recording_session_id'] ?? 'Nije dostupno' }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Trajanje snimanja</dt><dd class="text-right">Nije dostupno</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Proxy Live / DVR</dt><dd class="text-right">{{ $selected['proxy_live_available'] ? 'Dostupan' : 'Nedostupan' }} / {{ $selected['proxy_dvr_available'] ? 'Dostupan' : 'Nedostupan' }}</dd></div>
                        </dl>

                        <h3 class="mt-7 text-sm font-bold uppercase tracking-widest text-[#c8ff45]">Tehnički podaci</h3>
                        <dl class="mt-3 divide-y divide-white/10 text-sm">
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Bitrate</dt><dd>{{ $selected['bitrate_kbps'] === null ? 'Nije dostupno' : $selected['bitrate_kbps'].' kb/s' }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">FPS</dt><dd>{{ $selected['fps'] ?? 'Nije dostupno' }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Rezolucija</dt><dd>{{ $selected['resolution'] ?? 'Nije dostupno' }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Audio kanali</dt><dd>{{ $selected['audio_channels'] ?? 'Nije dostupno' }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Audio nivoi</dt><dd>Nije dostupno</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">RTT</dt><dd>{{ $selected['rtt_ms'] === null ? 'Nije dostupno' : $selected['rtt_ms'].' ms' }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Gubitak paketa</dt><dd>{{ $selected['packet_loss_percent'] === null ? 'Nije dostupno' : $selected['packet_loss_percent'].'%' }}</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">SRT Caller / Listener</dt><dd>Nije dostupno</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Stream ID</dt><dd>Nije dostupno</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Status konfiguracije</dt><dd>Nije dostupno</dd></div>
                            <div class="flex justify-between gap-3 py-2"><dt class="text-[#a99abb]">Poslednja mock promena</dt><dd>{{ $selected['updated_at'] ?? 'Nije dostupno' }}</dd></div>
                        </dl>
                        @if (in_array('recording_identity_unverified', $selected['warnings'], true))
                            <p role="alert" class="mt-5 rounded-xl border border-amber-400/30 bg-amber-400/10 p-3 text-xs text-amber-200">Identitet snimanja nije potvrđen; medijski podaci su skriveni.</p>
                        @elseif (count($selected['warnings']) > 0)
                            <p role="alert" class="mt-5 rounded-xl border border-amber-400/30 bg-amber-400/10 p-3 text-xs text-amber-200">Kanal ima upozorenje. Detalji upozorenja nisu dostupni.</p>
                        @endif
                    @else
                        <h2 id="channel-detail-heading" class="text-lg font-bold">Detalji kanala</h2>
                        <p class="mt-2 text-sm text-[#bcb4ca]">{{ count($channels) === 0 ? 'Nema kanala za detaljni prikaz.' : 'Izaberite kanal za tehničke podatke i povezanu utakmicu.' }}</p>
                    @endif
                </aside>
            </div>
        @endif
    </div>
@endsection
