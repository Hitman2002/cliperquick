@props(['channel'])

<article {{ $attributes->merge(['class' => 'min-w-0 overflow-hidden rounded-xl border border-[#4d3d63] bg-[#120d1c]/95 shadow-[0_10px_30px_rgba(0,0,0,0.35)]']) }} aria-label="{{ $channel['channel_name'] }}">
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
