<div class="mx-auto max-w-[1600px] pb-8 text-white lg:h-[calc(100dvh-3rem)] lg:pb-0" data-live-monitoring data-clips-url="{{ route('operator.live-monitoring.clips') }}">
    <a href="{{ route('operator.live-monitoring.channels') }}" class="mb-4 inline-flex rounded-lg border border-[#c8ff45]/50 bg-[#c8ff45]/10 px-3 py-2 text-xs font-semibold text-[#d5ff62] hover:bg-[#c8ff45]/20 focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Pregled Media Engine kanala</a>
    <div class="grid gap-4 lg:h-full lg:min-h-0 lg:grid-cols-2 lg:grid-rows-2">
        @for ($slot = 1; $slot <= 4; $slot++)
            @php($assignment = $monitorSlots->get($slot))
            @php($monitorUrl = $assignment['url'] ?? null)
            <section data-live-monitor-card data-monitor-slot="{{ $slot }}" @if ($assignment) data-event-id="{{ $assignment['event']->id }}" @endif @if ($monitorUrl) data-monitor-url="{{ $monitorUrl }}" @endif class="min-w-0 overflow-hidden rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 shadow-[0_12px_35px_rgba(0,0,0,0.4)] lg:flex lg:min-h-0 lg:flex-col" aria-label="Stream {{ $slot }}{{ $assignment ? ': '.$assignment['event']->home_team.' — '.$assignment['event']->away_team : '' }}">
                <div data-monitor-frame class="relative m-3 aspect-video overflow-hidden rounded-xl border border-[#4b405b] bg-black lg:m-2 lg:min-h-0 lg:flex-1 lg:aspect-auto">
                    <video data-monitor-video hidden muted loop playsinline preload="none" class="absolute inset-0 h-full w-full object-contain" aria-label="Video streama {{ $slot }}"></video>
                    <div data-monitor-placeholder class="absolute inset-0 flex flex-col items-center justify-center gap-2 px-5 text-center">
                        <span class="text-3xl text-[#c8ff45]" aria-hidden="true">◉</span>
                        <p class="text-sm font-semibold">{{ $monitorUrl ? 'Učitavanje streama' : ($assignment ? 'Event nema video izvor' : 'Nema dodeljenog eventa') }}</p>
                    </div>
                    <button data-monitor-select type="button" aria-label="Izaberi stream {{ $slot }}" aria-keyshortcuts="{{ $slot }}" aria-pressed="false" class="absolute inset-0 z-10 w-full cursor-pointer focus-visible:outline-2 focus-visible:outline-offset-[-4px] focus-visible:outline-[#c8ff45]"></button>
                    <div data-monitor-controls class="absolute bottom-2 left-1/2 z-20 hidden -translate-x-1/2 items-center gap-1 rounded-xl border border-[#5c426e] bg-[#171120]/95 px-2 py-1 text-[#f0eafa] shadow-[0_8px_20px_#0009] backdrop-blur-sm">
                        <button data-monitor-back type="button" disabled aria-label="Vrati 5 sekundi" title="Vrati 5 sekundi" class="flex size-7 items-center justify-center rounded-md border border-[#5a466e] bg-[#241a31] text-[11px] font-semibold hover:bg-[#3b2950] focus-visible:outline-2 focus-visible:outline-[#c8ff45] disabled:opacity-40">−5</button>
                        <button data-monitor-play type="button" disabled aria-label="Pusti stream" title="Pusti / pauziraj" class="flex h-7 min-w-14 items-center justify-center rounded-md border border-[#c8ff45]/50 bg-[#c8ff45]/10 px-2 text-[11px] font-semibold text-[#d5ff62] hover:bg-[#c8ff45]/20 focus-visible:outline-2 focus-visible:outline-[#c8ff45] disabled:opacity-40">Play</button>
                        <button data-monitor-forward type="button" disabled aria-label="Napred 5 sekundi" title="Napred 5 sekundi" class="flex size-7 items-center justify-center rounded-md border border-[#5a466e] bg-[#241a31] text-[11px] font-semibold hover:bg-[#3b2950] focus-visible:outline-2 focus-visible:outline-[#c8ff45] disabled:opacity-40">+5</button>
                        <button data-monitor-mute type="button" disabled aria-label="Uključi zvuk" aria-pressed="false" title="Uključi zvuk" class="flex size-7 items-center justify-center rounded-full hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-[#c8ff45] disabled:opacity-40">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="size-5"><path d="M4 9v6h4l5 4V5L8 9H4Z"/><path data-monitor-sound-waves class="hidden" d="M16 8a5 5 0 0 1 0 8m2-11a9 9 0 0 1 0 14"/><path data-monitor-sound-off d="m17 9 4 6m0-6-4 6"/></svg>
                        </button>
                        <button data-monitor-fullscreen type="button" disabled aria-label="Prikaži preko celog ekrana" title="Ceo ekran" class="flex size-7 items-center justify-center rounded-full hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-[#c8ff45] disabled:opacity-40">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="size-5"><path d="M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5"/></svg>
                        </button>
                    </div>
                </div>

                <div class="border-t border-white/10 bg-[#171120] px-3 py-3 lg:shrink-0">
                    <div class="relative overflow-hidden rounded-lg border border-[#4d3764] bg-[#21172d] px-2 pt-1 pb-3 focus-within:ring-2 focus-within:ring-[#c8ff45]/60">
                        <div class="relative z-10 flex justify-between font-mono text-[8px] leading-3 tabular-nums text-[#c5b5e4]" aria-hidden="true">
                            @foreach (range(0, 8) as $tick)
                                <span data-monitor-tick="{{ $tick }}">00:00</span>
                            @endforeach
                        </div>
                        <div class="pointer-events-none absolute inset-x-2 top-3 bottom-0 grid grid-cols-8" aria-hidden="true">
                            @foreach (range(1, 8) as $line)
                                <span class="border-l border-[#8f6ca8]/30 @if ($loop->last) border-r @endif"></span>
                            @endforeach
                        </div>
                        <div class="relative z-10 mt-1 h-5 rounded border border-[#a354d9] bg-gradient-to-r from-[#53217e] to-[#a847d8] shadow-[0_0_12px_#8f3bc266]" aria-hidden="true"></div>
                        <div data-monitor-markers class="pointer-events-none absolute inset-x-2 top-5 z-40 h-5" aria-label="Pristigli klipovi" role="img"></div>
                        <div class="pointer-events-none absolute inset-x-2 top-1 bottom-1 z-20" aria-hidden="true">
                            <span data-monitor-handle class="absolute top-0 bottom-0 left-[1%] w-px -translate-x-1/2 bg-[#c8ff45] shadow-[0_0_8px_#c8ff45]">
                                <span class="absolute -top-0.5 -left-[3px] size-2 rotate-45 bg-[#c8ff45]"></span>
                            </span>
                        </div>
                        <input data-monitor-seek type="range" min="0" max="1000" value="0" disabled aria-label="Timeline streama {{ $slot }}" class="absolute inset-0 z-30 h-full w-full cursor-pointer opacity-0 disabled:cursor-not-allowed">
                    </div>
                    <p data-monitor-status role="status" hidden class="text-xs text-rose-300"></p>
                </div>
            </section>
        @endfor
    </div>
</div>
