@props(['event', 'size' => 'sm', 'theme' => 'default', 'cachedImages' => false])

@php
    $isLarge = $size === 'lg';
    $neon = $theme === 'neon';
    $homeInitials = \Illuminate\Support\Str::of($event->home_team)->substr(0, 3)->upper();
    $awayInitials = \Illuminate\Support\Str::of($event->away_team)->substr(0, 3)->upper();
    $venueImageUrl = $event->venueImageUrl();
    $competitionIconUrl = $event->competitionIconUrl($cachedImages);
    $homeClubLogoUrl = $event->homeClubLogoUrl($cachedImages);
    $awayClubLogoUrl = $event->awayClubLogoUrl($cachedImages);
    $badgeSize = $isLarge ? 'h-16 w-16 text-lg' : 'h-11 w-11 text-xs 2xl:h-14 2xl:w-14 2xl:text-sm';
    $iconBadgeSize = $isLarge ? 'h-11 w-11' : 'h-9 w-9 2xl:h-11 2xl:w-11';
    $iconImageSize = $isLarge ? 'h-7 w-7' : 'h-5 w-5 2xl:h-7 2xl:w-7';
    $isLive = $event->status !== \App\EventStatus::Finished && $event->kickoff_at->isPast();
@endphp

<div
    data-event-kickoff="{{ $event->kickoff_at->toIso8601String() }}"
    data-event-status="{{ $event->status->value }}"
    @class([
        'relative flex items-center overflow-hidden text-white bg-cover bg-center',
        'h-32 justify-between gap-4 px-4 py-4 2xl:h-40 2xl:px-6' => ! $isLarge && $neon,
        'h-36 justify-between gap-4 px-5 py-4' => ! $isLarge && ! $neon,
        'flex-col justify-center gap-6 px-6 py-10 sm:px-10' => $isLarge,
    ])
    @if ($venueImageUrl && ! $neon)
        style="background-image: linear-gradient(to bottom right, rgba(11,25,52,.65), rgba(11,25,52,.8)), url('{{ $venueImageUrl }}')"
    @endif
>
    @unless ($venueImageUrl && ! $neon)
        <div class="absolute inset-0 {{ $neon ? 'bg-[#100b1b]' : 'bg-gradient-to-br '.$event->bannerGradient() }}"></div>
    @endunless
    @if ($neon)
        <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_bottom_right,rgba(109,45,210,0.75),transparent_48%)]"></div>
        <div class="pointer-events-none absolute -bottom-14 -right-8 h-20 w-44 -rotate-[20deg] rounded-[100%] bg-[#7237d1]/70 blur-lg"></div>
    @else
        <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_top_right,theme(colors.white/25%),transparent_60%)]"></div>
    @endif

    @if ($competitionIconUrl)
        <span class="absolute left-4 top-4 z-10 flex {{ $iconBadgeSize }} items-center justify-center overflow-hidden rounded-full bg-white/90 shadow ring-1 ring-black/5">
            <img src="{{ $competitionIconUrl }}" alt="{{ $event->competition }}" class="{{ $iconImageSize }} object-contain">
        </span>
    @else
        <span class="absolute left-4 top-4 z-10 inline-flex items-center gap-1.5 rounded-full bg-black/25 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide backdrop-blur-sm">
            {{ $event->competition }}
        </span>
    @endif

    <span class="absolute right-4 top-4 z-10 inline-flex items-center gap-1.5 rounded-full bg-black/35 px-2.5 py-1 text-[11px] font-semibold uppercase tracking-wide backdrop-blur-sm">
        <span data-event-live-label @class(['text-rose-200', 'hidden' => ! $isLive])><span class="relative inline-flex h-3 w-3 items-center justify-center" aria-hidden="true"><span class="absolute inset-0 animate-ping rounded-full bg-rose-400/60 motion-reduce:animate-none"></span><span class="relative h-2 w-2 rounded-full bg-rose-400"></span></span> LIVE</span>
        <span data-event-other-label @class(['hidden' => $isLive])>{{ $event->status === \App\EventStatus::Finished ? 'Završeno' : $event->kickoff_at->copy()->utc()->format('d.m.Y. H:i').' UTC' }}</span>
    </span>

    <div @class(['z-10 flex w-full items-center justify-center text-white', 'mt-6 gap-4' => ! $isLarge, 'max-w-xl gap-6 sm:gap-10' => $isLarge])>
        <div class="flex flex-1 flex-col items-center gap-1.5">
            @if ($homeClubLogoUrl)
                <img src="{{ $homeClubLogoUrl }}" alt="{{ $event->home_team }}" class="{{ $badgeSize }} rounded-full bg-white/20 object-cover ring-2 ring-white/30">
            @else
                <span class="flex {{ $badgeSize }} items-center justify-center rounded-full bg-white/20 font-bold backdrop-blur-sm">{{ $homeInitials }}</span>
            @endif
            <span @class(['max-w-[90px] truncate font-medium text-white/90', 'text-xs 2xl:max-w-[135px] 2xl:text-sm' => ! $isLarge, 'text-center text-sm font-semibold' => $isLarge])>{{ $event->home_team }}</span>
        </div>

        <div class="shrink-0 text-center">
            @if ($event->scoreLabel())
                <p @class(['font-bold leading-none', 'text-2xl' => ! $isLarge, 'text-4xl' => $isLarge])>{{ $event->scoreLabel() }}</p>
                @if ($event->resultNote())
                    <p class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-white/80">{{ $event->resultNote() }}</p>
                @endif
            @else
                <p @class(['font-semibold text-white/80', 'text-sm' => ! $isLarge, 'text-xl' => $isLarge])>VS</p>
            @endif
        </div>

        <div class="flex flex-1 flex-col items-center gap-1.5">
            @if ($awayClubLogoUrl)
                <img src="{{ $awayClubLogoUrl }}" alt="{{ $event->away_team }}" class="{{ $badgeSize }} rounded-full bg-white/20 object-cover ring-2 ring-white/30">
            @else
                <span class="flex {{ $badgeSize }} items-center justify-center rounded-full bg-white/20 font-bold backdrop-blur-sm">{{ $awayInitials }}</span>
            @endif
            <span @class(['max-w-[90px] truncate font-medium text-white/90', 'text-xs 2xl:max-w-[135px] 2xl:text-sm' => ! $isLarge, 'text-center text-sm font-semibold' => $isLarge])>{{ $event->away_team }}</span>
        </div>
    </div>

    @if ($isLarge)
        <p class="z-10 text-sm text-white/80">{{ $event->kickoff_at->copy()->utc()->format('d.m.Y. H:i') }} UTC</p>
    @endif
</div>
