@props(['event', 'theme' => 'default'])

@php($isLive = $event->status !== \App\EventStatus::Finished && $event->kickoff_at->isPast())

<article data-event-live="{{ $isLive ? 'true' : 'false' }}" data-event-kickoff="{{ $event->kickoff_at->toIso8601String() }}" data-event-status="{{ $event->status->value }}" class="event-card group flex min-h-[268px] flex-col overflow-hidden rounded-2xl border border-[#d5ff62]/70 bg-[#120d1c]/95 shadow-[0_8px_24px_rgba(0,0,0,0.42)] transition hover:-translate-y-0.5 hover:border-[#d5ff62] hover:shadow-[0_0_26px_rgba(213,255,98,0.17)] 2xl:min-h-[320px]">
    <x-event-poster :event="$event" size="sm" theme="neon" :cached-images="true" />

    <div class="flex flex-1 flex-col gap-3 border-t border-white/10 px-4 py-4 2xl:px-5 2xl:py-5">
        <div>
            <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#bcb4ca] 2xl:text-xs">{{ $event->sport->label() }} · {{ $event->competition }}</p>
            <h3 class="mt-1 truncate text-sm font-bold text-white 2xl:text-base" title="{{ $event->home_team }} – {{ $event->away_team }}">{{ $event->home_team }} – {{ $event->away_team }}</h3>
            <p class="mt-1 text-xs text-[#bcb4ca] 2xl:text-sm">{{ $event->kickoff_at->copy()->utc()->format('d.m.Y. H:i') }} UTC</p>
        </div>
        <div class="mt-auto grid grid-cols-2 gap-2">
            <a href="{{ route('operator.events.show', $event) }}" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-[#d5ff62] px-3 py-2.5 text-xs font-bold text-[#171321] transition hover:bg-[#e2ff91] 2xl:py-3 2xl:text-sm">Otvori <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-3.5 w-3.5" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></a>
            <button type="button" data-open-modal="edit-event-{{ $event->id }}-modal" data-event-edit-url="{{ route('operator.events.edit', $event) }}" class="rounded-xl border border-white/15 px-3 py-2.5 text-xs font-semibold text-white transition hover:border-[#d5ff62] hover:text-[#d5ff62] disabled:opacity-50 2xl:py-3 2xl:text-sm">Uredi</button>
        </div>
    </div>
</article>
