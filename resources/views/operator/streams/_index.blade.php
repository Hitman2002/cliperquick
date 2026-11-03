<div class="mx-auto max-w-6xl space-y-8 pb-8">
    <section class="relative overflow-hidden rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 shadow-[0_18px_48px_rgba(0,0,0,0.35)]" aria-labelledby="add-stream-heading">
        <div class="pointer-events-none absolute -right-20 -top-24 h-56 w-80 rounded-full bg-[#6b2dcc]/25 blur-3xl" aria-hidden="true"></div>
        <div class="relative flex items-center gap-4 border-b border-white/10 px-5 py-5 sm:px-7">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-xl border border-[#c8ff45]/25 bg-[#c8ff45]/10 text-[#c8ff45] shadow-[0_0_22px_rgba(200,255,69,0.1)]" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-6"><path d="M4 9a8 8 0 0 1 16 0M7 9a5 5 0 0 1 10 0M10 9a2 2 0 0 1 4 0M12 13v7" stroke-linecap="round"/><circle cx="12" cy="11" r="1" fill="currentColor" stroke="none"/></svg>
            </span>
            <div>
                <h1 id="add-stream-heading" class="text-xl font-bold text-white">Dodaj stream</h1>
                <p class="mt-0.5 text-sm text-[#bcb4ca]">Unesite naziv, protokol i adresu izvora.</p>
            </div>
        </div>
        <form method="POST" action="{{ route('operator.streams.store') }}" class="relative grid gap-5 p-5 sm:grid-cols-2 sm:p-7">
            @csrf
            <div>
                <label for="stream-name" class="mb-2 block text-xs font-semibold text-[#c5b7d8]">Naziv streama</label>
                <input id="stream-name" name="name" type="text" required maxlength="255" value="{{ old('name') }}" placeholder="Npr. Ipswich – Liverpool" class="h-11 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-4 text-sm text-white placeholder:text-[#9e92ad] focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/15" @error('name') aria-invalid="true" aria-describedby="stream-name-error" @enderror>
                @error('name') <p id="stream-name-error" class="mt-1.5 text-xs text-rose-300">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="stream-protocol" class="mb-2 block text-xs font-semibold text-[#c5b7d8]">Protokol</label>
                <select id="stream-protocol" name="protocol" required class="h-11 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-4 text-sm text-white focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/15" @error('protocol') aria-invalid="true" aria-describedby="stream-protocol-error" @enderror>
                    <option value="hls" @selected(old('protocol', 'hls') === 'hls')>HLS (.m3u8)</option>
                    <option value="rtsp" @selected(old('protocol') === 'rtsp')>RTSP</option>
                    <option value="rtmp" @selected(old('protocol') === 'rtmp')>RTMP</option>
                    <option value="srt" @selected(old('protocol') === 'srt')>SRT</option>
                </select>
                @error('protocol') <p id="stream-protocol-error" class="mt-1.5 text-xs text-rose-300">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2">
                <label for="stream-url" class="mb-2 block text-xs font-semibold text-[#c5b7d8]">Link streama</label>
                <input id="stream-url" name="url" type="text" inputmode="url" spellcheck="false" autocomplete="off" required maxlength="2048" value="{{ old('url') }}" placeholder="https://example.com/live/index.m3u8" class="h-11 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-4 font-mono text-sm text-white placeholder:text-[#9e92ad] focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/15" @error('url') aria-invalid="true" aria-describedby="stream-url-error" @enderror>
                @error('url') <p id="stream-url-error" class="mt-1.5 text-xs text-rose-300">{{ $message }}</p> @enderror
            </div>
            <div class="flex justify-end border-t border-white/10 pt-5 sm:col-span-2">
                <button type="submit" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#c8ff45] px-6 text-sm font-bold text-[#171321] shadow-[0_0_20px_rgba(200,255,69,0.18)] transition hover:bg-[#dcff84] hover:shadow-[0_0_28px_rgba(200,255,69,0.3)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45] focus-visible:ring-offset-2 focus-visible:ring-offset-[#120d1c]">Sačuvaj stream <span aria-hidden="true">→</span></button>
            </div>
        </form>
    </section>

    <section aria-labelledby="streams-heading">
        <div class="mb-5 flex items-center justify-between gap-4">
            <div>
                <h2 id="streams-heading" class="text-lg font-bold text-white">Moji streamovi</h2>
                <p class="mt-1 text-xs text-[#bcb4ca]">Sačuvani izvori spremni za povezivanje sa eventima.</p>
            </div>
            <span class="inline-flex min-w-9 items-center justify-center rounded-lg border border-[#c8ff45]/25 bg-[#c8ff45]/10 px-2.5 py-1 text-xs font-bold text-[#c8ff45]">{{ $streams->total() }}</span>
        </div>
        @if ($streams->isEmpty())
            <div class="rounded-2xl border border-dashed border-[#514762] bg-[#140f21]/90 px-6 py-14 text-center text-sm text-[#bcb4ca]">Kada sačuvate stream, pojaviće se ovde.</div>
        @else
            <div class="grid gap-5 lg:grid-cols-2">
                @foreach ($streams as $stream)
                    <article class="group relative min-w-0 overflow-hidden rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 shadow-[0_10px_28px_rgba(0,0,0,0.35)] transition hover:border-[#c8ff45]/70 hover:shadow-[0_0_24px_rgba(200,255,69,0.1)]" data-stream-preview>
                        <div class="pointer-events-none absolute -bottom-16 -right-10 h-28 w-48 rounded-full bg-[#6a2fd1]/25 blur-2xl" aria-hidden="true"></div>
                        <div class="relative flex items-start gap-4 p-5">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-[#241a31] text-[#c8ff45]" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5"><path d="M4 9a8 8 0 0 1 16 0M7 9a5 5 0 0 1 10 0M10 9a2 2 0 0 1 4 0M12 13v7" stroke-linecap="round"/><circle cx="12" cy="11" r="1" fill="currentColor" stroke="none"/></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-3">
                                    <h3 class="truncate text-base font-bold text-white" title="{{ $stream->name }}">{{ $stream->name }}</h3>
                                    <span class="shrink-0 rounded-full border border-[#c8ff45]/25 bg-[#c8ff45]/10 px-2.5 py-1 text-[10px] font-bold uppercase tracking-[0.12em] text-[#c8ff45]">{{ $stream->protocol }}</span>
                                </div>
                                <p class="mt-2 break-all font-mono text-xs leading-5 text-[#aaa2bb]">{{ $stream->url }}</p>
                            </div>
                        </div>
                        @if ($stream->protocol === 'hls' || ($stream->protocol === 'srt' && $stream->srtPath()))
                            <div class="relative flex flex-wrap items-center justify-between gap-2 border-t border-white/10 px-5 py-3.5">
                                <button type="button" data-open-stream-preview class="inline-flex min-h-9 items-center rounded-lg border border-[#c8ff45]/35 bg-[#c8ff45]/10 px-3 text-xs font-bold text-[#c8ff45] transition hover:border-[#c8ff45] hover:bg-[#c8ff45]/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]">▶ Pregledaj stream</button>
                                @if ($stream->protocol === 'srt')<p class="text-[11px] text-[#aaa2bb]">Pregled radi uz lokalnu HLS konverziju.</p>@endif
                                <p data-stream-preview-error role="status" hidden class="w-full text-xs text-rose-300"></p>
                            </div>
                            <video data-stream-video data-hls-url="{{ $stream->protocol === 'srt' ? $stream->localHlsPreviewUrl($stream->srtPath()) : $stream->url }}" hidden class="aspect-video w-full border-t border-white/10 bg-black" controls autoplay muted playsinline preload="none"></video>
                        @else
                            <p class="relative border-t border-white/10 px-5 py-3.5 text-xs text-[#aaa2bb]">{{ $stream->protocol === 'srt' ? 'Za SRT pregled dodajte streamid=read:putanja ili streamid=publish:putanja u adresu izvora.' : 'Za pregled u pregledaču potreban je HLS izvor.' }}</p>
                        @endif
                    </article>
                @endforeach
            </div>
            <div class="mt-6">{{ $streams->links() }}</div>
        @endif
    </section>
</div>
