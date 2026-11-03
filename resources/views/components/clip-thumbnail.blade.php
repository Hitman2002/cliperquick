@props(['clip', 'size' => 'sm', 'theme' => 'default'])

@php
    $event = $clip->event;
    $isLarge = $size === 'lg';
    $neon = $theme === 'neon' && ! $isLarge;
    $heightClass = $isLarge ? 'aspect-video' : 'h-40';
    $playButtonSize = $isLarge ? 'h-16 w-16' : 'h-11 w-11';
    $playIconSize = $isLarge ? 'h-7 w-7' : 'h-5 w-5';
    $posterPath = $clip->posterPath();
    $hasPoster = $posterPath && \Illuminate\Support\Facades\Storage::disk('local')->exists($posterPath);
@endphp

<div class="relative flex {{ $heightClass }} flex-col overflow-hidden {{ $neon ? 'bg-[#100b1c]' : 'bg-gradient-to-br '.$event->bannerGradient() }}">
    @if ($hasPoster)
        <img src="{{ route('operator.clips.poster', $clip) }}" alt="" loading="lazy" class="absolute inset-0 h-full w-full object-cover">
        <div class="pointer-events-none absolute inset-0 bg-[#0b1934]/20"></div>
    @endif
    <div class="pointer-events-none absolute inset-0 {{ $neon ? 'bg-gradient-to-b from-[#100b1c]/20 to-transparent' : 'bg-[radial-gradient(circle_at_top_right,theme(colors.white/25%),transparent_60%)]' }}"></div>

    @unless ($isLarge)
    <div class="relative z-10 flex h-10 items-center justify-center gap-2 px-3 py-1.5 text-xs font-semibold text-white backdrop-blur-sm {{ $neon ? 'bg-[#120d1c]/95' : 'bg-black/30' }}">
        @if ($event->homeClubLogoUrl())
            <img src="{{ $event->homeClubLogoUrl() }}" alt="{{ $event->home_team }}" class="h-4 w-4 rounded-full object-cover">
        @endif
        <span>
            @if ($clip->home_score_at_clip !== null)
                {{ $clip->home_score_at_clip }} - {{ $clip->away_score_at_clip }}
            @else
                {{ $event->scoreLabel() ?? 'VS' }}
            @endif
        </span>
        @if ($event->awayClubLogoUrl())
            <img src="{{ $event->awayClubLogoUrl() }}" alt="{{ $event->away_team }}" class="h-4 w-4 rounded-full object-cover">
        @endif
        @if ($clip->minute)
            <span class="text-white/70">· {{ $clip->minute }}'</span>
        @endif
        @if ($neon)
            <span class="absolute right-2 top-1/2 inline-flex -translate-y-1/2 items-center gap-1 rounded-full bg-black/45 px-2 py-0.5 text-[11px] font-semibold text-white">
                <svg viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3 text-amber-400" aria-hidden="true"><path d="M10 1.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L10 14.9l-5.2 2.7 1-5.8L1.5 7.7l5.9-.9L10 1.5z"/></svg>
                {{ $clip->rating }}
            </span>
        @endif
    </div>
    @endunless

    <div class="relative z-10 flex flex-1 items-center justify-center">
        <span class="flex {{ $playButtonSize }} items-center justify-center rounded-full bg-white/90 text-[#0b1934] shadow">
            <svg viewBox="0 0 24 24" fill="currentColor" class="ml-0.5 {{ $playIconSize }}"><path d="M8 5v14l11-7z"/></svg>
        </span>
    </div>

    @unless ($isLarge)
    @unless ($neon)
    <span class="absolute right-2 top-2 z-10 inline-flex items-center gap-1 rounded-full bg-black/40 px-2 py-0.5 text-[11px] font-semibold text-white backdrop-blur-sm">
        <svg viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3 text-amber-400"><path d="M10 1.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L10 14.9l-5.2 2.7 1-5.8L1.5 7.7l5.9-.9L10 1.5z"/></svg>
        {{ $clip->rating }}
    </span>
    @endunless

    <span class="absolute bottom-2 right-2 z-10 rounded bg-black/60 px-1.5 py-0.5 text-[11px] font-medium text-white">
        {{ $clip->durationLabel() }}
    </span>
    @endunless
</div>
