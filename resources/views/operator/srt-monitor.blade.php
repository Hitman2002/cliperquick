@extends('layouts.operator')

@section('content')
    <div data-srt-monitor data-status-url="{{ route('operator.srt-monitor.status') }}" class="mx-auto max-w-7xl space-y-5 pb-8">
        <header class="rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 p-4 text-white shadow-[0_18px_48px_rgba(0,0,0,0.35)] sm:p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-[#c8ff45]">Produkcija · SRT</p>
                    <h1 class="mt-1 text-xl font-bold sm:text-2xl">Nadzor dolaznih strimova</h1>
                </div>
                <p data-monitor-updated role="status" class="rounded-lg border border-white/10 px-3 py-2 text-xs text-[#bcb4ca]">Provera u toku.</p>
            </div>
            <div role="tablist" aria-label="Pregled SRT portova i snimaka" class="mt-5 flex gap-2 overflow-x-auto border-t border-white/10 pt-4">
                <button id="srt-assigned-tab" data-srt-tab="assigned" type="button" role="tab" aria-controls="srt-assigned-panel" aria-selected="true" tabindex="0" class="min-h-11 shrink-0 rounded-xl bg-[#c8ff45] px-4 py-2 text-sm font-bold text-[#171321] focus:outline-none focus-visible:ring-2 focus-visible:ring-white">Dodeljeni portovi <span data-srt-count="assigned" class="ml-1 rounded-md bg-black/10 px-1.5 py-0.5 text-xs">0</span></button>
                <button id="srt-unassigned-tab" data-srt-tab="unassigned" type="button" role="tab" aria-controls="srt-unassigned-panel" aria-selected="false" tabindex="-1" class="min-h-11 shrink-0 rounded-xl border border-white/10 bg-white/[0.03] px-4 py-2 text-sm font-bold text-[#bcb4ca] focus:outline-none focus-visible:ring-2 focus-visible:ring-white">Nedodeljeni portovi <span data-srt-count="unassigned" class="ml-1 rounded-md bg-white/10 px-1.5 py-0.5 text-xs">0</span></button>
                <button id="srt-finished-tab" data-srt-tab="finished" type="button" role="tab" aria-controls="srt-finished-panel" aria-selected="false" tabindex="-1" class="min-h-11 shrink-0 rounded-xl border border-white/10 bg-white/[0.03] px-4 py-2 text-sm font-bold text-[#bcb4ca] focus:outline-none focus-visible:ring-2 focus-visible:ring-white">Završeni lajvovi <span data-srt-count="finished" class="ml-1 rounded-md bg-white/10 px-1.5 py-0.5 text-xs">0</span></button>
            </div>
            <details class="mt-3 text-xs text-[#aaa2bb]">
                <summary class="w-fit cursor-pointer hover:text-white">Kako radi nadzor</summary>
                <p class="mt-2 max-w-3xl leading-relaxed">Signal i kvalitet se osvežavaju na svakih 5 sekundi. Grafovi čuvaju poslednja 2 minuta merenja i posle osvežavanja stranice. Otvoreni portovi su u dodeljenim, zatvoreni u nedodeljenim, a završeni DVR snimci ostaju u istoriji. Kada se job završi i signal izostane 15 minuta, sistem završava aktivni DVR, čeka prenos na Storage Box i tek onda oslobađa port. Bez sačuvanog DVR-a port ostaje otvoren. Prebacivanje režima nakratko prekida vezu sa pošiljaocem.</p>
            </details>
        </header>

        @if ($errors->has('mode') || $errors->has('dvr') || $errors->has('name') || $errors->has('destination'))
            <p role="alert" class="rounded-xl border border-rose-400/30 bg-rose-500/10 px-5 py-3 text-sm text-rose-300">{{ $errors->first() }}</p>
        @endif

        <section id="srt-assigned-panel" data-srt-panel="assigned" role="tabpanel" aria-labelledby="srt-assigned-tab" tabindex="0">
            <p class="mb-3 text-sm text-[#bcb4ca]">Otvoreni portovi za prijem i praćenje signala.</p>
            <div data-srt-grid="assigned" class="grid gap-3 md:grid-cols-3 md:items-stretch">
            @foreach ($feeds as $feed)
                @php($dvr = $feed['dvr'] ?? ['preview_seconds' => 0, 'full_preview_seconds' => 0, 'recording' => false, 'active_session' => null, 'archives' => []])
                @php($activeWaitingForSignal = $dvr['active_session'] && ($dvr['active_session']['seconds'] ?? 0) === 0)
                <article data-srt-port="{{ $feed['port'] }}" data-initial-mode="{{ $feed['mode'] }}" data-archive-url-template="{{ route('operator.srt-monitor.archive.show', [$feed['port'], '__SESSION__']) }}" class="min-w-0 rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 p-4 text-white shadow-[0_10px_28px_rgba(0,0,0,0.35)] md:p-3 xl:p-4">
                    <div class="flex flex-wrap items-start justify-between gap-2 md:flex-col xl:flex-row">
                        <div class="min-w-0">
                            <p class="font-mono text-xs font-semibold text-[#c8ff45]">UDP {{ $feed['port'] }}</p>
                            <h2 data-feed-name class="mt-1 break-words text-base font-bold leading-snug">{{ $feed['mode'] === 'closed' ? 'Slobodan port' : $feed['name'] }}</h2>
                        </div>
                        <span data-signal-on @if($feed['receiving'] !== true || $feed['mode'] === 'closed') hidden @endif class="rounded-full border border-[#c8ff45]/25 bg-[#c8ff45]/10 px-2.5 py-1 text-xs font-bold text-[#c8ff45]">Signal stiže</span>
                        <span data-signal-off @if($feed['receiving'] === true) hidden @endif class="rounded-full border border-white/10 bg-[#241a31] px-2.5 py-1 text-xs font-bold text-[#bcb4ca]">{{ $feed['receiving'] === false ? 'Nema signala' : 'Status nedostupan' }}</span>
                        <span data-port-closed @if($feed['mode'] !== 'closed') hidden @endif class="rounded-full border border-amber-300/30 bg-amber-300/10 px-2.5 py-1 text-xs font-bold text-amber-200">Port zatvoren</span>
                    </div>
                    <p data-closed-help @if($feed['mode'] !== 'closed') hidden @endif class="mt-3 text-xs leading-relaxed text-[#bcb4ca]">Port ne prima signal. Stari DVR snimci su u tabu „Završeni lajvovi“. Promeni naziv i otvori port kada budeš spreman za novi meč.</p>
                    <div data-live-details @if($feed['mode'] === 'closed') hidden @endif>
                    <dl class="mt-3 space-y-2 border-t border-white/10 pt-3 text-xs">
                        <div class="flex items-center justify-between gap-2 md:block xl:flex"><dt class="text-[#bcb4ca]">Režim</dt><dd data-mode class="font-semibold md:mt-0.5 xl:mt-0">{{ $feed['mode'] === 'plain' ? 'Bez Stream ID-a' : ($feed['mode'] === 'streamid' ? 'Sa Stream ID-om' : ($feed['mode'] === 'closed' ? 'Zatvoren' : 'Nedostupan')) }}</dd></div>
                        <div class="flex items-center justify-between gap-2 md:block xl:flex"><dt class="text-[#bcb4ca]">Video/audio</dt><dd data-tracks class="break-words text-right font-semibold md:mt-0.5 md:text-left xl:mt-0 xl:text-right">{{ $feed['receiving'] && $feed['tracks'] !== [] ? implode(', ', $feed['tracks']) : '—' }}</dd></div>
                        <div class="flex items-center justify-between gap-2 md:block xl:flex"><dt class="text-[#bcb4ca]">Rezolucija</dt><dd data-resolution class="font-semibold md:mt-0.5 xl:mt-0">{{ $feed['receiving'] ? ($feed['video_resolution'] ?? '—') : '—' }}</dd></div>
                        <div class="flex items-center justify-between gap-2 md:block xl:flex"><dt class="text-[#bcb4ca]">Poslednji HLS pregled</dt><dd data-preview class="font-semibold md:mt-0.5 xl:mt-0">{{ $feed['last_preview_at'] ?? '—' }}</dd></div>
                    </dl>
                    <div class="mt-3 grid gap-2 border-t border-white/10 pt-3 sm:grid-cols-2 md:grid-cols-1 xl:grid-cols-2">
                        <section class="min-w-0 rounded-xl border border-white/10 bg-white/[0.03] p-2" aria-label="Kvalitet video prenosa">
                            <div class="flex items-baseline justify-between gap-2">
                                <h3 class="text-xs font-semibold text-[#bcb4ca]">Ulazni bitrate</h3>
                                <strong data-bitrate class="text-sm text-[#c8ff45]">{{ $feed['receiving'] ? 'Meri se…' : '—' }}</strong>
                            </div>
                            <svg data-bitrate-chart role="img" aria-label="Graf bitratea još nema dovoljno podataka" viewBox="0 0 300 52" preserveAspectRatio="none" class="mt-2 h-10 w-full overflow-visible" aria-hidden="false">
                                <path d="M0 51 H300" fill="none" stroke="#4d3d63" stroke-width="1" />
                                <path data-bitrate-line fill="none" stroke="#c8ff45" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" />
                            </svg>
                            <p data-bitrate-range class="mt-1 text-[10px] text-[#aaa2bb]">Merenje počinje kada stigne signal.</p>
                        </section>
                        <section class="min-w-0 rounded-xl border border-white/10 bg-white/[0.03] p-2" aria-label="Stabilnost dolaznog signala">
                            <div class="flex items-baseline justify-between gap-2">
                                <h3 class="text-xs font-semibold text-[#bcb4ca]">Kontinuitet signala</h3>
                                <strong data-signal-summary class="text-sm text-white">—</strong>
                            </div>
                            <div data-signal-chart role="img" aria-label="Graf signala još nema dovoljno podataka" class="mt-2 flex h-10 items-end gap-0.5"></div>
                            <p class="mt-1 text-[10px] text-[#aaa2bb]">Zeleno: signal · crveno: prekid · sivo: nepoznato</p>
                        </section>
                    </div>
                    <p data-frame-errors class="mt-2 text-xs text-[#aaa2bb]">Greške kadrova: {{ $feed['inbound_frame_errors'] ?? '—' }}</p>
                    <section class="mt-3 space-y-2 border-t border-white/10 pt-3 text-xs" aria-label="DVR za ovaj port">
                        <h3 class="text-sm font-bold">DVR i sačuvani snimci</h3>
                        <p>HLS prozor: <strong data-dvr-preview>{{ intdiv($dvr['preview_seconds'], 60) }} min {{ $dvr['preview_seconds'] % 60 }} s</strong></p>
                        <p>Puni DVR u pregledu: <strong data-dvr-full>{{ $dvr['full_preview_seconds'] > 0 ? intdiv($dvr['full_preview_seconds'], 60).' min' : '—' }}</strong></p>
                        <p>Trajni arhiv: <strong data-dvr-state class="{{ $dvr['recording'] ? 'text-[#c8ff45]' : 'text-[#bcb4ca]' }}">{{ $dvr['recording'] ? 'Čuvanje uključeno' : ($dvr['active_session'] ? 'Čeka signal ili oporavak' : 'Čuvanje isključeno') }}</strong></p>
                        <p>Lokacija: <strong data-dvr-location>{{ ($dvr['active_session']['destination'] ?? 'local') === 'storage_box' ? 'Storage Box · '.($activeWaitingForSignal ? 'čeka signal' : (($dvr['active_session']['sync_state'] ?? null) === 'complete' ? 'prenos završen' : (($dvr['active_session']['sync_state'] ?? null) === 'retrying' ? 'prenos se ponavlja' : 'prenos u toku')).(isset($dvr['active_session']['sync_percent']) ? ' · '.number_format($dvr['active_session']['sync_percent'], 1, ',', '').'%' : '')) : 'Lokalno' }}</strong></p>
                        <div data-dvr-progress-wrap role="progressbar" aria-label="Prenos DVR-a na Storage Box" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $dvr['active_session']['sync_percent'] ?? 0 }}" @if(($dvr['active_session']['destination'] ?? null) !== 'storage_box' || $activeWaitingForSignal || ! isset($dvr['active_session']['sync_percent'])) hidden @endif class="h-1.5 overflow-hidden rounded-full bg-white/10">
                            <div data-dvr-progress-fill class="h-full rounded-full bg-[#c8ff45] transition-[width] duration-500" style="width: {{ $dvr['active_session']['sync_percent'] ?? 0 }}%"></div>
                        </div>
                        <p>Trenutni snimak: <strong data-dvr-duration>{{ $dvr['active_session'] ? intdiv($dvr['active_session']['seconds'], 60).' min' : '—' }}</strong></p>
                        <details data-dvr-start @if($dvr['recording'] && ($dvr['active_session']['destination'] ?? 'local') === 'storage_box') hidden @endif class="rounded-lg border border-[#c8ff45]/40 bg-[#c8ff45]/10">
                            <summary data-dvr-start-button class="min-h-10 cursor-pointer list-none px-3 py-3 text-center font-bold text-[#c8ff45] hover:bg-[#c8ff45]/10">{{ ($dvr['active_session']['destination'] ?? null) === 'storage_box' ? 'Nastavi čuvanje DVR-a' : ($dvr['active_session'] ? 'Izaberi lokaciju postojećeg DVR-a' : 'Sačuvaj sav dostupni DVR') }}</summary>
                            <form method="POST" action="{{ route('operator.srt-monitor.archive.start', $feed['port']) }}" class="space-y-2 border-t border-[#c8ff45]/20 p-3">
                                @csrf
                                @if(($dvr['active_session']['destination'] ?? null) === 'storage_box')
                                    <input type="hidden" name="destination" value="{{ $dvr['active_session']['destination'] ?? 'local' }}">
                                    <p class="text-[#bcb4ca]">Nastavi prenos na Storage Box.</p>
                                @else
                                    <fieldset class="space-y-2">
                                        <legend class="mb-2 font-semibold">Gde da sačuvam {{ $dvr['active_session'] ? 'postojeći' : 'dostupni' }} DVR?</legend>
                                        <label class="flex cursor-pointer items-center gap-2"><input type="radio" name="destination" value="local" checked class="accent-[#c8ff45]"> Lokalno na serveru</label>
                                        <label class="flex cursor-pointer items-center gap-2"><input type="radio" name="destination" value="storage_box" class="accent-[#c8ff45]"> Storage Box · livestream-dvr</label>
                                    </fieldset>
                                @endif
                                <button type="submit" class="min-h-10 w-full rounded-lg bg-[#c8ff45] px-3 py-2 font-bold text-[#171321] hover:bg-[#dcff84]">Potvrdi čuvanje</button>
                            </form>
                        </details>
                        <form data-dvr-stop method="POST" action="{{ route('operator.srt-monitor.archive.stop', $feed['port']) }}" @if(! $dvr['recording']) hidden @endif>
                            @csrf
                            <button type="submit" class="min-h-10 w-full rounded-lg border border-amber-300/30 px-3 py-2 font-bold text-amber-200 hover:bg-amber-300/10">Zaustavi dalje čuvanje</button>
                        </form>
                        <p class="text-[11px] text-[#aaa2bb]">Zaustavljanje ne briše već sačuvani snimak. Kratki HLS pregled radi odvojeno.</p>
                        @if($dvr['archives'] !== [])
                            <div class="space-y-1 border-t border-white/10 pt-2">
                                <p class="font-semibold text-[#bcb4ca]">Arhiva ovog porta</p>
                                @foreach($dvr['archives'] as $archive)
                                    @php($archiveWaitingForSignal = ($archive['is_current'] ?? false) && ($archive['seconds'] ?? 0) === 0 && empty($archive['stopped_at']))
                                    <div class="flex flex-wrap items-center justify-between gap-1">
                                        <span>{{ $archive['title'] }} · {{ intdiv($archive['seconds'], 60) }} min · {{ number_format($archive['size_bytes'] / 1073741824, 2) }} GB · {{ ($archive['destination'] ?? 'local') === 'storage_box' ? 'Storage Box' : 'Lokalno' }}<span data-archive-sync="{{ $archive['id'] }}">@if(($archive['destination'] ?? 'local') === 'storage_box') · {{ $archiveWaitingForSignal ? 'Čeka signal' : (($archive['sync_state'] ?? null) === 'complete' ? 'Prenos završen' : (($archive['sync_state'] ?? null) === 'retrying' ? 'Prenos se ponavlja' : 'Prenos u toku')) }}@if(! $archiveWaitingForSignal && isset($archive['sync_percent'])) · {{ number_format($archive['sync_percent'], 1, ',', '') }}%@endif @endif</span></span>
                                        @if($archive['seconds'] > 0)
                                            <a href="{{ route('operator.srt-monitor.archive.show', [$feed['port'], $archive['id']]) }}" class="font-bold text-[#c8ff45] hover:underline">Pregledaj</a>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </section>
                    </div>
                    <form method="POST" action="{{ route('operator.srt-monitor.update', $feed['port']) }}" class="mt-3 border-t border-white/10 pt-3">
                        @csrf
                        <button data-switch-button name="mode" value="{{ $feed['mode'] === 'streamid' ? 'plain' : 'streamid' }}" type="submit" @if(! in_array($feed['mode'], ['plain', 'streamid'], true)) hidden @endif class="min-h-11 w-full rounded-xl bg-[#c8ff45] px-3 py-2 text-xs font-bold text-[#171321] hover:bg-[#dcff84]">{{ $feed['mode'] === 'streamid' ? 'Prebaci na režim bez ID-a' : 'Prebaci na režim sa ID-om' }}</button>
                        <button data-close-button name="mode" value="closed" type="submit" @if(! in_array($feed['mode'], ['plain', 'streamid'], true)) hidden @endif onclick="return confirm('Zatvaranje porta prekida dolazni signal. Nastaviti?')" class="mt-2 min-h-10 w-full rounded-xl border border-rose-400/30 px-3 py-2 text-xs font-bold text-rose-200 hover:bg-rose-400/10">Zatvori port</button>
                        <div data-open-buttons @if($feed['mode'] !== 'closed') hidden @endif class="grid gap-2">
                            <button name="mode" value="streamid" type="submit" class="min-h-10 rounded-xl bg-[#c8ff45] px-3 py-2 text-xs font-bold text-[#171321]">Otvori sa Stream ID-om</button>
                            <button name="mode" value="plain" type="submit" class="min-h-10 rounded-xl border border-[#c8ff45]/40 px-3 py-2 text-xs font-bold text-[#c8ff45]">Otvori bez Stream ID-a</button>
                        </div>
                    </form>
                    <details class="mt-3 border-t border-white/10 pt-3 text-xs">
                        <summary class="cursor-pointer font-semibold text-[#bcb4ca]">Promeni naziv za novi meč</summary>
                        <form method="POST" action="{{ route('operator.srt-monitor.rename', $feed['port']) }}" class="mt-2 flex flex-col gap-2">
                            @csrf
                            <input name="name" value="{{ $feed['name'] }}" minlength="3" maxlength="120" required class="min-h-10 min-w-0 rounded-lg border border-white/20 bg-[#21182f] px-3 text-white">
                            <button type="submit" class="min-h-10 rounded-lg border border-white/20 px-3 font-semibold hover:bg-white/10">Sačuvaj naziv</button>
                        </form>
                    </details>
                </article>
            @endforeach
            </div>
            <p data-srt-empty="assigned" hidden class="rounded-2xl border border-dashed border-[#4d3d63] bg-[#120d1c]/80 p-8 text-center text-sm text-[#bcb4ca]">Nema otvorenih portova. Otvori port u tabu „Nedodeljeni portovi“.</p>
        </section>
        <section id="srt-unassigned-panel" data-srt-panel="unassigned" role="tabpanel" aria-labelledby="srt-unassigned-tab" tabindex="0" hidden class="hidden">
            <p class="mb-3 text-sm text-[#bcb4ca]">Zatvoreni portovi koje možeš da otvoriš za novi prijem.</p>
            <div data-srt-grid="unassigned" class="grid gap-3 md:grid-cols-3 md:items-stretch"></div>
            <p data-srt-empty="unassigned" class="rounded-2xl border border-dashed border-[#4d3d63] bg-[#120d1c]/80 p-8 text-center text-sm text-[#bcb4ca]">Trenutno nema zatvorenih portova.</p>
        </section>
        <section id="srt-finished-panel" data-srt-panel="finished" role="tabpanel" aria-labelledby="srt-finished-tab" tabindex="0" hidden class="hidden">
            <p class="mb-3 text-sm text-[#bcb4ca]">Završeni DVR snimci ostaju dostupni i kada se port ponovo dodeli.</p>
            <div data-srt-finished-list class="grid gap-3 md:grid-cols-2 xl:grid-cols-3"></div>
            <p data-srt-empty="finished" class="rounded-2xl border border-dashed border-[#4d3d63] bg-[#120d1c]/80 p-8 text-center text-sm text-[#bcb4ca]">Još nema završenih DVR snimaka.</p>
        </section>
    </div>

    <script>
        (() => {
            const monitor = document.querySelector('[data-srt-monitor]');
            const updated = monitor.querySelector('[data-monitor-updated]');
            const sampleCount = 24;
            const sampleIntervalMs = 5000;
            const historyWindowMs = sampleCount * sampleIntervalMs;
            const storageKey = 'cliperquick:srt-monitor:history:v1';
            const tabStorageKey = 'cliperquick:srt-monitor:tab:v1';
            const tabNames = ['assigned', 'unassigned', 'finished'];
            const cards = new Map(Array.from(monitor.querySelectorAll('[data-srt-port]'), card => [Number(card.dataset.srtPort), card]));
            const tabs = new Map(Array.from(monitor.querySelectorAll('[data-srt-tab]'), tab => [tab.dataset.srtTab, tab]));
            const panels = new Map(Array.from(monitor.querySelectorAll('[data-srt-panel]'), panel => [panel.dataset.srtPanel, panel]));
            let finishedSignature = '';

            function selectTab(name) {
                const selected = tabNames.includes(name) ? name : 'assigned';
                for (const tabName of tabNames) {
                    const tab = tabs.get(tabName);
                    const active = tabName === selected;
                    tab.setAttribute('aria-selected', String(active));
                    tab.tabIndex = active ? 0 : -1;
                    tab.classList.toggle('bg-[#c8ff45]', active);
                    tab.classList.toggle('text-[#171321]', active);
                    tab.classList.toggle('border', !active);
                    tab.classList.toggle('border-white/10', !active);
                    tab.classList.toggle('bg-white/[0.03]', !active);
                    tab.classList.toggle('text-[#bcb4ca]', !active);
                    panels.get(tabName).hidden = !active;
                    panels.get(tabName).classList.toggle('hidden', !active);
                }
                try { localStorage.setItem(tabStorageKey, selected); } catch { /* Browsing still works without storage. */ }
            }

            function finishedCard(port, archive) {
                const card = cards.get(port);
                const article = document.createElement('article');
                article.className = 'min-w-0 rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 p-4 text-white shadow-[0_10px_28px_rgba(0,0,0,0.35)]';
                const label = document.createElement('p');
                label.className = 'font-mono text-xs font-semibold text-[#c8ff45]';
                label.textContent = `UDP ${port}`;
                const title = document.createElement('h2');
                title.className = 'mt-1 break-words text-base font-bold';
                title.textContent = archive.title ?? `Arhiv ${port}`;
                const detail = document.createElement('p');
                detail.className = 'mt-3 text-xs text-[#bcb4ca]';
                const size = Number.isFinite(archive.size_bytes) ? ` · ${(archive.size_bytes / 1073741824).toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} GB` : '';
                detail.textContent = `${duration(archive.seconds)}${size}`;
                const location = document.createElement('p');
                location.className = 'mt-2 text-xs text-[#bcb4ca]';
                location.textContent = archive.destination === 'storage_box' ? `Storage Box · ${syncLabel(archive.sync_state, archive.sync_percent)}` : 'Lokalno na serveru';
                const footer = document.createElement('div');
                footer.className = 'mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-white/10 pt-3';
                const ended = document.createElement('span');
                ended.className = 'text-xs text-[#aaa2bb]';
                const stoppedAt = new Date(archive.stopped_at);
                ended.textContent = Number.isNaN(stoppedAt.getTime()) ? 'Snimanje završeno' : `Završeno ${stoppedAt.toLocaleString('sr-RS', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })}`;
                footer.append(ended);
                if (card && archive.seconds > 0) {
                    const link = document.createElement('a');
                    link.href = card.dataset.archiveUrlTemplate.replace('__SESSION__', encodeURIComponent(archive.id));
                    link.dataset.finishedArchiveLink = `${port}:${archive.id}`;
                    link.className = 'font-bold text-[#c8ff45] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]';
                    link.textContent = 'Pregledaj DVR';
                    footer.append(link);
                }
                article.append(label, title, detail, location, footer);
                return article;
            }

            function organize(feeds) {
                let assigned = 0;
                let unassigned = 0;
                const finished = [];
                for (const feed of feeds) {
                    const card = cards.get(Number(feed.port));
                    if (!card) continue;
                    const group = feed.mode === 'closed' ? 'unassigned' : 'assigned';
                    const grid = monitor.querySelector(`[data-srt-grid="${group}"]`);
                    if (card.parentElement !== grid) grid.append(card);
                    if (group === 'assigned') assigned++; else unassigned++;
                    for (const archive of feed.dvr?.archives ?? []) {
                        if (archive.stopped_at) finished.push({ port: feed.port, archive });
                    }
                }
                finished.sort((a, b) => b.archive.stopped_at.localeCompare(a.archive.stopped_at));
                const signature = JSON.stringify(finished.map(item => [item.port, item.archive.id, item.archive.title, item.archive.seconds, item.archive.size_bytes, item.archive.destination, item.archive.sync_state, item.archive.sync_percent, item.archive.stopped_at]));
                if (signature !== finishedSignature) {
                    const focusedLink = document.activeElement?.dataset?.finishedArchiveLink;
                    const list = monitor.querySelector('[data-srt-finished-list]');
                    list.replaceChildren(...finished.map(item => finishedCard(item.port, item.archive)));
                    if (focusedLink) Array.from(list.querySelectorAll('[data-finished-archive-link]')).find(link => link.dataset.finishedArchiveLink === focusedLink)?.focus({ preventScroll: true });
                    finishedSignature = signature;
                }
                for (const [name, count] of Object.entries({ assigned, unassigned, finished: finished.length })) {
                    monitor.querySelector(`[data-srt-count="${name}"]`).textContent = count;
                    monitor.querySelector(`[data-srt-empty="${name}"]`).hidden = count > 0;
                }
            }

            for (const [index, name] of tabNames.entries()) {
                tabs.get(name).addEventListener('click', () => selectTab(name));
                tabs.get(name).addEventListener('keydown', event => {
                    const next = event.key === 'ArrowRight' ? (index + 1) % tabNames.length
                        : event.key === 'ArrowLeft' ? (index + tabNames.length - 1) % tabNames.length
                            : event.key === 'Home' ? 0 : event.key === 'End' ? tabNames.length - 1 : null;
                    if (next === null) return;
                    event.preventDefault();
                    selectTab(tabNames[next]);
                    tabs.get(tabNames[next]).focus();
                });
            }
            try { selectTab(localStorage.getItem(tabStorageKey)); } catch { selectTab('assigned'); }
            organize(Array.from(cards.values(), card => ({ port: Number(card.dataset.srtPort), mode: card.dataset.initialMode, dvr: { archives: [] } })));

            function recentSamples(samples, now = Date.now()) {
                return samples.filter(sample => sample && typeof sample === 'object'
                    && Number.isFinite(sample.time)
                    && sample.time <= now
                    && sample.time >= now - historyWindowMs
                    && (sample.receiving === true || sample.receiving === false || sample.receiving === null)
                    && (sample.rate === null || (Number.isFinite(sample.rate) && sample.rate >= 0)))
                    .slice(-sampleCount);
            }

            function restoreHistory() {
                try {
                    const stored = JSON.parse(localStorage.getItem(storageKey) ?? '{}');
                    const restored = new Map();
                    for (const card of monitor.querySelectorAll('[data-srt-port]')) {
                        const port = Number(card.dataset.srtPort);
                        const samples = stored?.[port];
                        if (Array.isArray(samples)) restored.set(port, recentSamples(samples));
                    }
                    return restored;
                } catch {
                    return new Map();
                }
            }

            const history = restoreHistory();

            function saveHistory() {
                try {
                    localStorage.setItem(storageKey, JSON.stringify(Object.fromEntries(history)));
                } catch {
                    // The live graph still works when browser storage is unavailable.
                }
            }

            function renderCharts(card, samples) {
                const now = Date.now();
                const firstSlot = Math.floor(now / sampleIntervalMs) * sampleIntervalMs - (sampleCount - 1) * sampleIntervalMs;
                const slots = Array(sampleCount).fill(null);
                for (const sample of samples) {
                    const index = Math.floor((sample.time - firstSlot) / sampleIntervalMs);
                    if (index >= 0 && index < sampleCount) slots[index] = sample;
                }
                const known = slots.filter(sample => sample !== null && sample.receiving !== null);
                const receiving = known.filter(sample => sample.receiving);
                const continuity = known.length ? Math.round(receiving.length / known.length * 100) : null;
                card.querySelector('[data-signal-summary]').textContent = continuity === null ? '—' : `${continuity}%`;

                const signalChart = card.querySelector('[data-signal-chart]');
                signalChart.replaceChildren();
                for (const sample of slots) {
                    const bar = document.createElement('span');
                    bar.className = `min-w-0 flex-1 rounded-sm ${sample?.receiving === true ? 'h-full bg-[#c8ff45]' : sample?.receiving === false ? 'h-full bg-rose-400' : 'h-full bg-[#4d3d63]'}`;
                    signalChart.append(bar);
                }
                signalChart.setAttribute('aria-label', continuity === null ? 'Nema podataka o signalu' : `Signal prisutan u ${continuity}% zabeleženih merenja tokom poslednja 2 minuta`);

                const rates = slots.map(sample => sample?.rate ?? null);
                const maximum = Math.max(1, ...rates.filter(rate => rate !== null));
                const path = rates.map((rate, index) => {
                    if (rate === null) return '';
                    const x = index * 300 / (sampleCount - 1);
                    const y = 50 - Math.min(rate / maximum, 1) * 46;
                    return `${index === 0 || rates[index - 1] === null ? 'M' : 'L'}${x.toFixed(1)} ${y.toFixed(1)}`;
                }).join(' ');
                card.querySelector('[data-bitrate-line]').setAttribute('d', path);
                card.querySelector('[data-bitrate-chart]').setAttribute('aria-label', rates.some(rate => rate !== null) ? `Graf brzine prijema, do ${maximum.toFixed(1)} megabita u sekundi` : 'Graf bitratea još nema dovoljno podataka');
                card.querySelector('[data-bitrate-range]').textContent = rates.some(rate => rate !== null) ? `Skala: 0–${maximum.toFixed(1)} Mb/s · poslednja 2 minuta` : 'Merenje počinje kada stigne signal.';
            }

            function duration(seconds) {
                if (!Number.isFinite(seconds) || seconds <= 0) return '—';
                return `${Math.floor(seconds / 60)} min ${Math.floor(seconds % 60)} s`;
            }

            function syncLabel(state, percent, waitingForSignal = false) {
                if (waitingForSignal) return 'čeka signal';
                const label = state === 'complete' ? 'prenos završen' : state === 'retrying' ? 'prenos se ponavlja' : 'prenos u toku';
                return Number.isFinite(percent) ? `${label} · ${percent.toLocaleString('sr-RS', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%` : label;
            }

            for (const card of monitor.querySelectorAll('[data-srt-port]')) {
                const samples = history.get(Number(card.dataset.srtPort)) ?? [];
                renderCharts(card, samples);
                const latest = samples.at(-1);
                if (latest?.rate !== null && Number.isFinite(latest?.rate) && Date.now() - latest.time < sampleIntervalMs * 2) {
                    card.querySelector('[data-bitrate]').textContent = `${latest.rate.toFixed(1)} Mb/s`;
                }
            }

            async function refresh() {
                try {
                    const response = await fetch(monitor.dataset.statusUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                    if (!response.ok) throw new Error('Status nije dostupan');
                    const data = await response.json();
                    for (const feed of data.feeds) {
                        const card = monitor.querySelector(`[data-srt-port="${feed.port}"]`);
                        if (!card) continue;
                        card.querySelector('[data-feed-name]').textContent = feed.mode === 'closed' ? 'Slobodan port' : feed.name;
                        card.querySelector('[data-live-details]').hidden = feed.mode === 'closed';
                        card.querySelector('[data-closed-help]').hidden = feed.mode !== 'closed';
                        card.querySelector('[data-signal-on]').hidden = feed.receiving !== true || feed.mode === 'closed';
                        card.querySelector('[data-signal-off]').hidden = feed.receiving === true || feed.mode === 'closed';
                        card.querySelector('[data-port-closed]').hidden = feed.mode !== 'closed';
                        card.querySelector('[data-signal-off]').textContent = feed.receiving === false ? 'Nema signala' : 'Status nedostupan';
                        card.querySelector('[data-mode]').textContent = feed.mode === 'plain' ? 'Bez Stream ID-a' : feed.mode === 'streamid' ? 'Sa Stream ID-om' : feed.mode === 'closed' ? 'Zatvoren' : 'Nedostupan';
                        card.querySelector('[data-tracks]').textContent = feed.receiving && feed.tracks.length ? feed.tracks.join(', ') : '—';
                        card.querySelector('[data-resolution]').textContent = feed.receiving ? (feed.video_resolution ?? '—') : '—';
                        card.querySelector('[data-preview]').textContent = feed.last_preview_at ?? '—';
                        card.querySelector('[data-frame-errors]').textContent = `Greške kadrova: ${feed.inbound_frame_errors ?? '—'}`;
                        const dvr = feed.dvr ?? {};
                        card.querySelector('[data-dvr-preview]').textContent = duration(dvr.preview_seconds);
                        card.querySelector('[data-dvr-full]').textContent = duration(dvr.full_preview_seconds);
                        card.querySelector('[data-dvr-state]').textContent = dvr.recording ? 'Čuvanje uključeno' : dvr.active_session ? 'Čeka signal ili oporavak' : 'Čuvanje isključeno';
                        card.querySelector('[data-dvr-location]').textContent = dvr.active_session?.destination === 'storage_box' ? `Storage Box · ${syncLabel(dvr.active_session.sync_state, dvr.active_session.sync_percent, dvr.active_session.seconds === 0)}` : 'Lokalno';
                        const progress = card.querySelector('[data-dvr-progress-wrap]');
                        const percent = dvr.active_session?.sync_percent;
                        progress.hidden = dvr.active_session?.destination !== 'storage_box' || dvr.active_session?.seconds === 0 || !Number.isFinite(percent);
                        if (!progress.hidden) {
                            progress.setAttribute('aria-valuenow', String(percent));
                            card.querySelector('[data-dvr-progress-fill]').style.width = `${Math.max(0, Math.min(100, percent))}%`;
                        }
                        for (const archive of dvr.archives ?? []) {
                            const state = Array.from(card.querySelectorAll('[data-archive-sync]')).find(element => element.dataset.archiveSync === archive.id);
                            if (state) state.textContent = archive.destination === 'storage_box' ? ` · ${syncLabel(archive.sync_state, archive.sync_percent, archive.is_current && archive.seconds === 0 && !archive.stopped_at)}` : '';
                        }
                        card.querySelector('[data-dvr-duration]').textContent = duration(dvr.active_session?.seconds);
                        card.querySelector('[data-dvr-start]').hidden = dvr.recording === true && dvr.active_session?.destination === 'storage_box';
                        card.querySelector('[data-dvr-start-button]').textContent = dvr.active_session?.destination === 'storage_box' ? 'Nastavi čuvanje DVR-a' : dvr.active_session ? 'Izaberi lokaciju postojećeg DVR-a' : 'Sačuvaj sav dostupni DVR';
                        card.querySelector('[data-dvr-stop]').hidden = dvr.recording !== true;
                        const samples = history.get(feed.port) ?? [];
                        const previous = samples.at(-1);
                        const now = Date.now();
                        const rate = feed.receiving === true && previous?.receiving === true
                            && now - previous.time <= sampleIntervalMs * 2
                            && feed.source_ready_at === previous.sourceReadyAt
                            && Number.isFinite(feed.inbound_bytes) && Number.isFinite(previous.bytes)
                            && feed.inbound_bytes >= previous.bytes && now > previous.time
                            ? (feed.inbound_bytes - previous.bytes) * 8 / (now - previous.time) / 1000
                            : null;
                        samples.push({ time: now, receiving: feed.receiving, bytes: feed.inbound_bytes, sourceReadyAt: feed.source_ready_at, rate });
                        history.set(feed.port, recentSamples(samples, now));
                        card.querySelector('[data-bitrate]').textContent = rate === null ? (feed.receiving ? 'Meri se…' : '—') : `${rate.toFixed(1)} Mb/s`;
                        renderCharts(card, history.get(feed.port));
                        const button = card.querySelector('[data-switch-button]');
                        button.hidden = !['plain', 'streamid'].includes(feed.mode);
                        card.querySelector('[data-close-button]').hidden = button.hidden;
                        card.querySelector('[data-open-buttons]').hidden = feed.mode !== 'closed';
                        button.textContent = feed.mode === 'streamid' ? 'Prebaci na režim bez ID-a' : 'Prebaci na režim sa ID-om';
                        button.value = feed.mode === 'streamid' ? 'plain' : 'streamid';
                    }
                    organize(data.feeds);
                    saveHistory();
                    updated.textContent = `Provereno u ${new Date().toLocaleTimeString('sr-RS')}`;
                } catch {
                    for (const card of monitor.querySelectorAll('[data-srt-port]')) {
                        renderCharts(card, history.get(Number(card.dataset.srtPort)) ?? []);
                    }
                    updated.textContent = 'Provera statusa nije uspela. Pokušavam ponovo.';
                }
            }

            refresh();
            window.setInterval(refresh, 5000);
        })();
    </script>
@endsection
