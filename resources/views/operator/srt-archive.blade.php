@extends('layouts.operator')

@section('content')
    <div class="mx-auto max-w-5xl space-y-5 pb-8 text-white">
        <a href="{{ route('operator.srt-monitor.index') }}" class="inline-flex text-sm font-semibold text-[#c8ff45] hover:underline">← Nazad na SRT nadzor</a>
        <div class="rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 p-5 sm:p-7">
            <p class="font-mono text-xs font-semibold text-[#c8ff45]">UDP {{ $port }}</p>
            <h1 class="mt-1 text-2xl font-bold">Sačuvani DVR</h1>
            <p class="mt-2 text-sm text-[#bcb4ca]">Snimak ostaje sačuvan i nakon što zaustavite dalje snimanje.</p>
            <video data-archive-video data-hls-url="{{ $playlistUrl }}" controls playsinline preload="metadata" class="mt-5 aspect-video w-full rounded-xl bg-black"></video>
            <p data-archive-error role="status" class="mt-3 text-sm text-rose-300" hidden></p>
        </div>
    </div>
    <script>
        (() => {
            const video = document.querySelector('[data-archive-video]');
            const error = document.querySelector('[data-archive-error]');
            const url = video.dataset.hlsUrl;
            const useNativePlayback = () => {
                if (video.canPlayType('application/vnd.apple.mpegurl')) {
                    video.src = url;
                    return;
                }
                error.textContent = 'Ovaj pregledač ne podržava HLS reprodukciju.';
                error.hidden = false;
            };
            const script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/hls.js@1.7.3/dist/hls.min.js';
            script.onload = () => {
                if (!window.Hls?.isSupported()) {
                    useNativePlayback();
                    return;
                }
                const hls = new window.Hls({ enableWorker: true });
                hls.loadSource(url);
                hls.attachMedia(video);
                hls.on(window.Hls.Events.ERROR, (_event, data) => {
                    if (data.fatal) {
                        error.textContent = 'Snimak trenutno nije dostupan za reprodukciju.';
                        error.hidden = false;
                    }
                });
                window.addEventListener('pagehide', () => hls.destroy(), { once: true });
            };
            script.onerror = () => {
                useNativePlayback();
            };
            document.head.append(script);
        })();
    </script>
@endsection
