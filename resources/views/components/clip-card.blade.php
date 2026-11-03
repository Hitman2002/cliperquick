@props(['clip'])

<article class="group relative flex min-h-[330px] flex-col overflow-hidden rounded-2xl border border-white/10 bg-[#120d1c]/95 shadow-[0_8px_24px_rgba(0,0,0,0.35)] transition hover:-translate-y-0.5 hover:border-[#d5ff62]/70 hover:shadow-[0_0_22px_rgba(213,255,98,0.16)]">
    <button type="button" data-open-modal="clip-{{ $clip->id }}-modal" aria-label="Pregledaj video: {{ $clip->highlightTitle() }}" class="block w-full text-left focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[#d5ff62]">
        <x-clip-thumbnail :clip="$clip" theme="neon" />
    </button>

    <div class="relative flex flex-1 flex-col gap-3 px-4 py-4">
        <div class="pointer-events-none absolute -bottom-10 -right-8 h-16 w-36 -rotate-[20deg] rounded-[100%] bg-[#6a2fd1]/45 blur-md" aria-hidden="true"></div>
        <div class="relative">
            <h3 class="truncate text-sm font-bold leading-5 text-white" title="{{ $clip->highlightTitle() }}">{{ $clip->highlightTitle() }}</h3>
            @if ($clip->team_name)
                <p class="mt-1 min-h-8 text-xs leading-4 text-[#bcb4ca]">
                    <span>{{ $clip->team_name }}</span>
                </p>
            @endif
            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide {{ $clip->typeBadgeClasses() }}">{{ $clip->typeLabel() }}</span>
                @unless ($clip->status === \App\ClipStatus::Pending)
                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide {{ $clip->status->badgeClasses() }}">{{ $clip->status->label() }}</span>
                @endunless
            </div>
        </div>
        <button type="button" data-open-modal="clip-{{ $clip->id }}-modal" class="relative mt-auto inline-flex min-h-10 items-center justify-center gap-1.5 rounded-xl bg-[#d5ff62] px-4 py-2.5 text-xs font-bold text-[#171321] transition hover:bg-[#e2ff91]">
            Pregledaj video
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-3.5 w-3.5" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
        </button>
    </div>

    @include('operator.clips._modal', ['clip' => $clip])
</article>
