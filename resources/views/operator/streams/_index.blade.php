<div class="mx-auto max-w-6xl space-y-7">
    <section class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" aria-labelledby="add-stream-heading">
        <div class="border-b border-slate-100 px-6 py-5 sm:px-7">
            <h1 id="add-stream-heading" class="text-lg font-bold text-[#102447]">Dodaj stream</h1>
            <p class="mt-1 text-sm text-slate-500">Unesite naziv, protokol i adresu izvora.</p>
        </div>
        <form method="POST" action="{{ route('operator.streams.store') }}" class="grid gap-5 p-6 sm:grid-cols-2 sm:p-7">
            @csrf
            <div>
                <label for="stream-name" class="mb-1.5 block text-xs font-semibold text-slate-700">Naziv streama</label>
                <input id="stream-name" name="name" type="text" required maxlength="255" value="{{ old('name') }}" placeholder="Npr. Ipswich – Liverpool" class="w-full rounded-lg border border-slate-200 px-3.5 py-2.5 text-sm outline-none focus:border-[#315fae] focus:ring-2 focus:ring-[#315fae]/15" @error('name') aria-invalid="true" aria-describedby="stream-name-error" @enderror>
                @error('name') <p id="stream-name-error" class="mt-1.5 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="stream-protocol" class="mb-1.5 block text-xs font-semibold text-slate-700">Protokol</label>
                <select id="stream-protocol" name="protocol" required class="w-full rounded-lg border border-slate-200 bg-white px-3.5 py-2.5 text-sm outline-none focus:border-[#315fae] focus:ring-2 focus:ring-[#315fae]/15" @error('protocol') aria-invalid="true" aria-describedby="stream-protocol-error" @enderror>
                    <option value="hls" @selected(old('protocol', 'hls') === 'hls')>HLS (.m3u8)</option>
                    <option value="rtsp" @selected(old('protocol') === 'rtsp')>RTSP</option>
                    <option value="rtmp" @selected(old('protocol') === 'rtmp')>RTMP</option>
                    <option value="srt" @selected(old('protocol') === 'srt')>SRT</option>
                </select>
                @error('protocol') <p id="stream-protocol-error" class="mt-1.5 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div class="sm:col-span-2">
                <label for="stream-url" class="mb-1.5 block text-xs font-semibold text-slate-700">Link streama</label>
                <input id="stream-url" name="url" type="text" inputmode="url" spellcheck="false" autocomplete="off" required maxlength="2048" value="{{ old('url') }}" placeholder="https://example.com/live/index.m3u8" class="w-full rounded-lg border border-slate-200 px-3.5 py-2.5 font-mono text-sm outline-none focus:border-[#315fae] focus:ring-2 focus:ring-[#315fae]/15" @error('url') aria-invalid="true" aria-describedby="stream-url-error" @enderror>
                @error('url') <p id="stream-url-error" class="mt-1.5 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div class="flex justify-end sm:col-span-2">
                <button type="submit" class="rounded-lg bg-[#315fae] px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-[#244d93] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#315fae] focus-visible:ring-offset-2">Sačuvaj stream</button>
            </div>
        </form>
    </section>

    <section aria-labelledby="streams-heading">
        <div class="mb-4 flex items-center justify-between gap-4">
            <h2 id="streams-heading" class="text-base font-bold text-[#102447]">Moji streamovi</h2>
            <span class="rounded-md bg-[#e8efff] px-2.5 py-1 text-xs font-semibold text-[#315fae]">{{ $streams->total() }}</span>
        </div>
        @if ($streams->isEmpty())
            <div class="rounded-xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center text-sm text-slate-500">Kada sačuvate stream, pojaviće se ovde.</div>
        @else
            <div class="grid gap-4 lg:grid-cols-2">
                @foreach ($streams as $stream)
                    <article class="min-w-0 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" data-stream-preview>
                        <div class="flex items-start justify-between gap-4 p-5">
                            <div class="min-w-0">
                                <h3 class="truncate text-sm font-bold text-[#102447]">{{ $stream->name }}</h3>
                                <p class="mt-2 break-all font-mono text-xs text-slate-500">{{ $stream->url }}</p>
                            </div>
                            <span class="shrink-0 rounded-md bg-[#e8efff] px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-[#315fae]">{{ $stream->protocol }}</span>
                        </div>
                        @if ($stream->protocol === 'hls' || ($stream->protocol === 'srt' && $stream->srtPath()))
                            <div class="border-t border-slate-100 px-5 py-3">
                                <button type="button" data-open-stream-preview class="text-xs font-semibold text-[#315fae] hover:text-[#244d93]">▶ Pregledaj stream</button>
                                @if ($stream->protocol === 'srt')<p class="mt-1 text-[11px] text-slate-500">SRT se prikazuje dok radi lokalna HLS konverzija.</p>@endif
                                <p data-stream-preview-error role="status" hidden class="mt-2 text-xs text-rose-600"></p>
                            </div>
                            <video data-stream-video data-hls-url="{{ $stream->protocol === 'srt' ? $stream->localHlsPreviewUrl($stream->srtPath()) : $stream->url }}" hidden class="aspect-video w-full bg-black" controls autoplay muted playsinline preload="none"></video>
                        @else
                            <p class="border-t border-slate-100 px-5 py-3 text-xs text-slate-500">{{ $stream->protocol === 'srt' ? 'Za SRT pregled dodajte streamid=read:putanja ili streamid=publish:putanja u adresu izvora.' : 'Za pregled u pregledaču potreban je HLS izvor.' }}</p>
                        @endif
                    </article>
                @endforeach
            </div>
            <div class="mt-6">{{ $streams->links() }}</div>
        @endif
    </section>
</div>
