@php
    /** @var \App\Models\Clip $clip */
    $isBasketball = $clip->event->sport === \App\Sport::Basketball;
    $isActiveModal = (string) old('clip_modal_id') === (string) $clip->id;
    $oldValue = fn (string $key, mixed $default): mixed => $isActiveModal ? old($key, $default) : $default;
    $sourceUrl = $clip->source_video_url;
    $isHlsSource = $sourceUrl && str_ends_with(strtolower(parse_url($sourceUrl, PHP_URL_PATH) ?? ''), '.m3u8');
    $isMp4Source = $sourceUrl && str_ends_with(strtolower(parse_url($sourceUrl, PHP_URL_PATH) ?? ''), '.mp4');
    $isArchived = $clip->video_path && (str_starts_with($clip->video_path, 'approved-clips/') || str_starts_with($clip->video_path, 'final_highlights/'));
    $clipHlsReady = $isArchived && str_ends_with($clip->video_path, '.m3u8');
    $clipUrl = $clipHlsReady ? route('operator.clips.video.hls', [$clip, 'index.m3u8'])
        : ($isArchived ? route('operator.clips.video', $clip) : ($clip->video_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($clip->video_path) : null));
    $usesArchivedCut = $isArchived && $isHlsSource;
    $isUnarchivedLiveCut = $clip->isUnarchivedLiveCut();
    $contextReady = $clip->context_video_path
        && (str_ends_with($clip->context_video_path, '.m3u8')
            ? $clip->context_cut_in_seconds >= $clip->event->fineCutBeforeSeconds()
                && $clip->context_after_seconds >= $clip->event->fineCutAfterSeconds()
            : $clip->context_cut_in_seconds === $clip->event->fineCutBeforeSeconds()
                && $clip->context_after_seconds === $clip->event->fineCutAfterSeconds())
        && \Illuminate\Support\Facades\Storage::disk('local')->exists($clip->context_video_path);
    $contextHlsReady = $contextReady && str_ends_with($clip->context_video_path, '.m3u8');
    $canLoadContext = filled($clip->streamcutHighlight?->payload['inUtc'] ?? null);
    $videoUrl = $contextHlsReady ? route('operator.clips.context.hls', [$clip, 'index.m3u8'])
        : ($contextReady ? route('operator.clips.context.video', $clip)
            : ($isArchived ? $clipUrl
                : ($isMp4Source ? $sourceUrl
                    : (! $canLoadContext && $isHlsSource && str_starts_with(parse_url($sourceUrl, PHP_URL_PATH) ?? '', '/live-preview/') ? $sourceUrl : null))));
    $hasSource = $canLoadContext || filled($videoUrl);
    $isDirectMp4Cut = $isMp4Source && ! $isArchived && ! $contextReady;
    $cutIn = $oldValue('cut_in_seconds', $clip->cut_in_seconds ?? ($contextReady ? $clip->context_cut_in_seconds : 30));
    $cutOut = $oldValue('cut_out_seconds', $clip->cut_out_seconds ?? ($contextReady ? $clip->context_cut_out_seconds : (30 + $clip->duration_seconds)));
    $formatCutTime = fn (int $seconds): string => sprintf('%02d:%02d', intdiv(max(0, $seconds), 60), max(0, $seconds) % 60);
    $teamOptions = $clip->reviewTeamNames();
    $submittedTeam = $oldValue('team_name', $clip->team_name);
    $selectedTeam = $submittedTeam ?: $teamOptions[0];
    $selectedPlayer = $oldValue('player_name', $clip->player_name);
    $selectedRating = (int) $oldValue('rating', $clip->rating);
    $initialTags = $clip->tags ?? [];
    foreach ([['player', 'Igrač', $selectedPlayer], ['team', 'Tim', $selectedTeam], ['competition', 'Takmičenje', $clip->event->competition]] as [$key, $label, $value]) {
        if (filled($value) && ! collect($initialTags)->contains('key', $key)) {
            $initialTags[] = compact('key', 'label', 'value');
        }
    }
@endphp

<div class="clip-editor flex min-h-full flex-col rounded-2xl bg-[#0d0918] text-white lg:h-full lg:min-h-0" data-clip-editor data-has-source="{{ $hasSource ? '1' : '0' }}" data-direct-mp4-cut="{{ $isDirectMp4Cut ? '1' : '0' }}" data-clip-duration="{{ $clip->duration_seconds }}" data-context-url="{{ $canLoadContext && ! $contextReady ? route('operator.clips.context', $clip) : '' }}" data-csrf="{{ csrf_token() }}" data-context-ready="{{ $contextReady ? '1' : '0' }}" data-proxy-ready="{{ $contextReady ? '1' : '0' }}" data-context-before="{{ $clip->event->fineCutBeforeSeconds() }}" data-context-after="{{ $clip->event->fineCutAfterSeconds() }}">
    @if ((string) session('open_clip_modal') === (string) $clip->id && session('status'))
        <div class="border-b border-[#c8ff45]/20 bg-[#c8ff45]/10 px-5 py-3 text-sm font-semibold text-[#e3ffae] sm:px-7" role="status">{{ session('status') }}</div>
    @endif

    @if ($isActiveModal && $errors->any())
        <div class="border-b border-rose-400/25 bg-rose-400/10 px-5 py-3 text-sm text-rose-200 sm:px-7" role="alert">Proverite polja u desnom panelu. {{ $errors->first() }}</div>
    @endif

    <div class="grid lg:min-h-0 lg:flex-1 lg:grid-cols-[minmax(0,1fr)_320px] xl:grid-cols-[minmax(0,1fr)_360px]">
        <div class="clip-editor-media min-w-0 bg-[#0d0918] text-white lg:min-h-0">
            <div class="clip-video-frame relative flex aspect-video min-h-[180px] items-center justify-center bg-black">
                <video data-editor-video class="absolute inset-0 h-full w-full object-contain {{ $videoUrl ? '' : 'hidden' }}" playsinline preload="none" @if ($videoUrl && ($contextHlsReady || $clipHlsReady || ($isHlsSource && ! $usesArchivedCut && ! $contextReady))) data-hls-url="{{ $videoUrl }}" @elseif ($videoUrl) src="{{ $videoUrl }}" @endif></video>
                @unless ($videoUrl)
                    <div data-no-video class="absolute inset-0"><x-clip-thumbnail :clip="$clip" size="lg" /></div>
                    <div data-no-video-message class="relative z-10 mx-5 max-w-md rounded-2xl border border-white/20 bg-[#0b1934]/90 p-5 text-center shadow-xl backdrop-blur-sm">
                        <p class="text-base font-semibold">{{ $isUnarchivedLiveCut ? 'Snimak nije sačuvan' : 'Video još nije povezan' }}</p>
                        <p class="mt-2 text-sm leading-6 text-slate-300">{{ $isUnarchivedLiveCut ? 'Ovaj stariji klip je sačuvan bez video fajla, a njegov DVR prozor je istekao.' : 'Za ovaj klip nije sačuvan video snimak.' }}</p>
                    </div>
                @endunless
            </div>
            <div class="shrink-0 space-y-3 px-4 py-3 sm:px-5 sm:py-3">
                <div class="relative rounded-xl border border-[#392a50] bg-[#181123] px-3 py-2 sm:px-4">
                    <span class="sr-only" data-context-status aria-live="polite"></span>
                    <div class="grid items-center gap-2 xl:grid-cols-[minmax(0,1fr)_max-content_minmax(0,1fr)]">
                        <div class="hidden xl:block" aria-hidden="true"></div>
                        <div class="flex flex-wrap items-center justify-center gap-2 2xl:flex-nowrap">
                        <button type="button" data-mark-in title="Postavi početak reza na trenutni kadar" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[#695581] bg-[#241a34] px-2.5 font-mono text-xs font-semibold text-white transition hover:border-[#c8ff45] hover:bg-[#332444] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c8ff45] disabled:cursor-not-allowed disabled:opacity-40" {{ $hasSource ? '' : 'disabled' }}><span class="text-[#c5b7d8]">IN</span><span data-in-label class="tabular-nums text-[#c8ff45]">{{ $hasSource ? $formatCutTime((int) $cutIn) : '--:--' }}</span></button>
                        <div class="flex flex-wrap justify-end gap-1.5 lg:flex-nowrap" aria-label="Vrati snimak">
                            @foreach ([10, 5, 1] as $seconds)
                                <button type="button" data-step="-{{ $seconds }}" class="h-9 rounded-lg border border-white/15 bg-white/5 px-2.5 text-xs font-semibold tabular-nums text-slate-200 transition hover:border-white/30 hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:cursor-not-allowed disabled:opacity-40" aria-label="Vrati {{ $seconds }} sekundi" {{ $videoUrl ? '' : 'disabled' }}>−{{ $seconds }} s</button>
                            @endforeach
                        </div>
                        <button type="button" data-play-toggle class="h-10 min-w-24 rounded-xl bg-[#c8ff45] px-4 text-sm font-bold text-[#171321] shadow-[0_0_18px_rgba(200,255,69,0.2)] transition hover:bg-[#dbff88] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c8ff45] disabled:cursor-not-allowed disabled:opacity-40" {{ $videoUrl ? '' : 'disabled' }}><span data-play-label>Pusti</span></button>
                        <div class="flex flex-wrap justify-start gap-1.5 lg:flex-nowrap" aria-label="Pomeri snimak unapred">
                            @foreach ([1, 5, 10] as $seconds)
                                <button type="button" data-step="{{ $seconds }}" class="h-9 rounded-lg border border-white/15 bg-white/5 px-2.5 text-xs font-semibold tabular-nums text-slate-200 transition hover:border-white/30 hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white disabled:cursor-not-allowed disabled:opacity-40" aria-label="Napred {{ $seconds }} sekundi" {{ $videoUrl ? '' : 'disabled' }}>+{{ $seconds }} s</button>
                            @endforeach
                        </div>
                        <div role="group" aria-label="Zvuk klipa" class="ml-1 flex shrink-0 items-center gap-1.5">
                            <button data-clip-mute type="button" aria-label="Isključi zvuk" aria-pressed="false" title="Isključi zvuk" class="flex h-9 w-9 items-center justify-center rounded-lg border border-[#695581] bg-[#241a34] text-white transition hover:border-[#c8ff45] hover:bg-[#332444] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c8ff45]">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="h-4 w-4"><path d="M4 9v6h4l5 4V5L8 9H4Z"/><path data-volume-wave d="M16 9a4 4 0 0 1 0 6m2-9a8 8 0 0 1 0 12"/><path data-volume-slash class="hidden" d="m16 9 5 6m0-6-5 6"/></svg>
                            </button>
                            <input data-clip-volume type="range" min="0" max="100" value="30" aria-label="Jačina zvuka klipa" class="w-16 accent-[#c8ff45] sm:w-20">
                        </div>
                        <button type="button" data-mark-out title="Postavi kraj reza na trenutni kadar" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-[#695581] bg-[#241a34] px-2.5 font-mono text-xs font-semibold text-white transition hover:border-[#c8ff45] hover:bg-[#332444] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c8ff45] disabled:cursor-not-allowed disabled:opacity-40" {{ $hasSource ? '' : 'disabled' }}><span class="text-[#c5b7d8]">OUT</span><span data-out-label class="tabular-nums text-[#c8ff45]">{{ $hasSource ? $formatCutTime((int) $cutOut) : '--:--' }}</span></button>
                        <button type="button" data-mark-pivot title="Označi pivot (P)" class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-amber-300/50 bg-amber-300/10 px-2.5 font-mono text-xs font-semibold text-amber-200 transition hover:bg-amber-300/20 disabled:opacity-40" {{ $videoUrl ? '' : 'disabled' }}>PIVOT <span data-pivot-label>{{ $clip->pivot_milliseconds === null ? '--:--' : $formatCutTime(intdiv($clip->pivot_milliseconds, 1000)) }}</span></button>
                        </div>
                        <div class="text-right font-mono text-xs tabular-nums text-slate-300 xl:justify-self-end"><span data-current-time>00:00</span> <span class="text-slate-500">/</span> <span data-total-time>00:00</span></div>
                    </div>
                </div>

                <div class="rounded-xl border border-[#392a50] bg-[#181123] p-3 sm:p-4">
                    <div class="relative h-5 font-mono text-[11px] tabular-nums text-slate-300" data-time-scale aria-label="Vremenska skala"></div>
                    <div class="relative mt-1.5 h-12 overflow-hidden rounded-md border border-[#695581] bg-[#2b233b]" data-timeline>
                        <div class="pointer-events-none absolute inset-0" data-timeline-ticks></div>
                        <div class="pointer-events-none absolute inset-y-0 border-x-[3px] border-[#c8ff45] bg-[#6c29d0] shadow-[0_0_25px_rgba(119,45,229,.45)]" data-selection></div>
                        <div class="pointer-events-none absolute inset-y-0 w-0.5 bg-white shadow-[0_0_10px_white]" data-playhead></div>
                        <div data-pivot-marker hidden aria-hidden="true" class="pointer-events-none absolute inset-y-0 w-0.5 shadow-[0_0_10px_rgba(252,211,77,.8)]" style="z-index:30;background:#fbbf24"><span style="position:absolute;top:0;left:50%;transform:translateX(-50%);border-radius:4px;background:#fbbf24;color:#171321;padding:2px 5px;font:bold 11px/14px ui-monospace,monospace">P</span></div>
                        <input type="range" data-scrubber min="0" max="100" value="0" aria-label="Pomeranje kroz video" class="absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0" {{ $videoUrl ? '' : 'disabled' }}>
                        <button type="button" data-trim-handle="in" role="slider" aria-label="Početak reza" aria-orientation="horizontal" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" title="Povucite za promenu početka reza" class="absolute inset-y-0 z-20 flex w-5 -translate-x-1/2 touch-none cursor-ew-resize items-center justify-center focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[#c8ff45] disabled:hidden"><span class="flex h-8 w-3 items-center justify-center rounded border border-[#e3ffab] bg-[#c8ff45] shadow-[0_0_14px_rgba(200,255,69,0.35)]"><span class="h-3 w-0.5 rounded bg-[#24300c]"></span></span></button>
                        <button type="button" data-trim-handle="out" role="slider" aria-label="Kraj reza" aria-orientation="horizontal" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" title="Povucite za promenu kraja reza" class="absolute inset-y-0 z-20 flex w-5 -translate-x-1/2 touch-none cursor-ew-resize items-center justify-center focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-[#c8ff45] disabled:hidden"><span class="flex h-8 w-3 items-center justify-center rounded border border-[#e3ffab] bg-[#c8ff45] shadow-[0_0_14px_rgba(200,255,69,0.35)]"><span class="h-3 w-0.5 rounded bg-[#24300c]"></span></span></button>
                    </div>
                </div>
            </div>
        </div>

        <aside class="min-h-0 min-w-0 border-t border-[#3c2c53] bg-[#130d1f] [color-scheme:dark] lg:border-l lg:border-t-0" aria-label="Uređivanje podataka klipa">
            <form method="POST" action="{{ route('operator.clips.update', $clip) }}" class="flex h-full flex-col" data-clip-form>
                @csrf
                @method('PATCH')
                <input type="hidden" name="clip_modal_id" value="{{ $clip->id }}">
                <input type="hidden" name="cut_in_seconds" value="{{ $hasSource ? $cutIn : '' }}" data-cut-in>
                <input type="hidden" name="cut_out_seconds" value="{{ $hasSource ? $cutOut : '' }}" data-cut-out>
                <input type="hidden" name="pivot_milliseconds" value="{{ $oldValue('pivot_milliseconds', $clip->pivot_milliseconds) }}" data-pivot-input>
                <div class="grid min-h-0 flex-1 content-start gap-2 overflow-y-auto px-4 pb-3 pt-8" data-clip-fields>
                    <label class="block text-xs font-semibold text-[#c5b7d8]">Tip događaja
                        <select name="type" class="mt-1 w-full rounded-xl border border-[#3c2c53] bg-[#21182f] px-3 py-2 text-sm text-white focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/20">
                            @php($availableTypes = \App\ClipType::operatorTypes($clip->event->sport))
                            @foreach (in_array($clip->type, $availableTypes, true) ? $availableTypes : [...$availableTypes, $clip->type] as $type)
                                <option value="{{ $type->value }}" @selected($oldValue('type', $clip->type->value) === $type->value)>{{ $type->label() }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="text-xs font-semibold text-[#c5b7d8]">Tim
                            <select name="team_name" data-team-select class="mt-1 w-full rounded-xl border border-[#3c2c53] bg-[#21182f] px-3 py-2 text-sm focus:border-[#c8ff45] focus:outline-none">
                                @foreach ($teamOptions as $teamOption)
                                    <option value="{{ $teamOption }}" @selected($selectedTeam === $teamOption)>{{ $teamOption }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="relative text-xs font-semibold text-[#c5b7d8]" data-player-combobox>
                            <label for="clip-{{ $clip->id }}-player">Igrač</label>
                            <div class="relative mt-1">
                                <input id="clip-{{ $clip->id }}-player" type="search" name="player_name" value="{{ $selectedPlayer }}" data-player-input data-players-url="{{ route('operator.clips.players', $clip) }}" data-saved-team="{{ $clip->team_name }}" data-saved-player="{{ $clip->player_name }}" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="clip-{{ $clip->id }}-player-options" autocomplete="off" class="w-full rounded-xl border border-[#3c2c53] bg-[#21182f] px-3 py-2 pr-9 text-sm font-medium text-white focus:border-[#c8ff45] focus:outline-none">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="pointer-events-none absolute right-3 top-1/2 size-4 -translate-y-1/2 text-[#a99abb]" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>
                            </div>
                            <div id="clip-{{ $clip->id }}-player-options" data-player-options role="listbox" class="absolute left-0 right-0 z-40 mt-1 max-h-48 overflow-y-auto rounded-xl border border-[#3c2c53] bg-[#21182f] py-1 shadow-xl" hidden></div>
                            <span data-player-status class="mt-1 block text-[11px] font-normal text-[#b9abca]" aria-live="polite"></span>
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <label class="text-xs font-semibold text-[#c5b7d8]">Minut<input type="number" name="minute" min="0" max="130" value="{{ $oldValue('minute', $clip->minute) }}" class="mt-1 w-full rounded-xl border border-[#3c2c53] bg-[#21182f] px-3 py-2 text-sm"></label>
                        <label class="text-xs font-semibold text-[#c5b7d8]">{{ $isBasketball ? 'Poeni domaći' : 'Gol domaći' }}<input type="number" name="home_score_at_clip" min="0" max="{{ $isBasketball ? 255 : 99 }}" value="{{ $oldValue('home_score_at_clip', $clip->home_score_at_clip) }}" class="mt-1 w-full rounded-xl border border-[#3c2c53] bg-[#21182f] px-3 py-2 text-sm"></label>
                        <label class="text-xs font-semibold text-[#c5b7d8]">{{ $isBasketball ? 'Poeni gosti' : 'Gol gosti' }}<input type="number" name="away_score_at_clip" min="0" max="{{ $isBasketball ? 255 : 99 }}" value="{{ $oldValue('away_score_at_clip', $clip->away_score_at_clip) }}" class="mt-1 w-full rounded-xl border border-[#3c2c53] bg-[#21182f] px-3 py-2 text-sm"></label>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="text-xs font-semibold text-[#c5b7d8]">Trajanje isečenog klipa (s)<input type="number" name="duration_seconds" min="1" max="65535" readonly value="{{ $clip->duration_seconds }}" data-clip-duration class="mt-1 w-full cursor-not-allowed rounded-xl border border-[#3c2c53] bg-[#261d33] px-3 py-2 text-sm text-[#c5b7d8]"></label>
                        <label class="text-xs font-semibold text-[#c5b7d8]">Vreme događaja (UTC)<input type="datetime-local" disabled value="{{ $clip->occurred_at->copy()->utc()->format('Y-m-d\\TH:i') }}" class="mt-1 w-full cursor-not-allowed rounded-xl border border-[#3c2c53] bg-[#261d33] px-3 py-2 text-sm text-[#c5b7d8]"></label>
                    </div>
                    <div class="rounded-xl border border-[#3c2c53] bg-[#21182f] px-3 py-2.5">
                        <fieldset>
                            <legend class="mb-1 text-xs font-semibold text-[#ddd2ea]">Ocena <span data-rating-count class="ml-1 font-normal text-[#b9abca]">{{ $selectedRating }}/10</span></legend>
                            <div class="flex items-center justify-between gap-1" data-rating-stars>
                                @for ($i = 1; $i <= 10; $i++)
                                    <span class="relative shrink-0">
                                        <input type="radio" name="rating" id="clip-{{ $clip->id }}-rating-{{ $i }}" value="{{ $i }}" class="peer sr-only" aria-label="{{ $i }} od 10 zvezdica" @checked($selectedRating === $i) required>
                                        <label for="clip-{{ $clip->id }}-rating-{{ $i }}" data-rating-star="{{ $i }}" class="block size-5 cursor-pointer transition-colors xl:size-6 peer-focus-visible:rounded peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[#c8ff45] {{ $i <= $selectedRating ? 'text-[#c8ff45]' : 'text-[#756584]' }}">
                                            <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" class="size-full"><path d="m12 2 3.09 6.26L22 9.27l-5 4.87L18.18 21 12 17.77 5.82 21 7 14.14 2 9.27l6.91-1.01L12 2Z" /></svg>
                                        </label>
                                    </span>
                                @endfor
                            </div>
                        </fieldset>
                    </div>
                    <section class="rounded-xl border border-[#3c2c53] bg-[#21182f] px-3 py-2.5" data-tags-url="{{ route('operator.clips.tags', $clip) }}" aria-label="Tags klipa">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-xs font-bold uppercase tracking-wide text-[#ddd2ea]">Tags</h3>
                            <span class="text-[11px] text-[#a99abb]">Automatski podaci</span>
                        </div>
                        <div class="mt-3 space-y-3" data-tags-list>
                            @foreach (\App\Services\ClipTagBuilder::groups($initialTags) as $group)
                                <section data-tag-group="{{ $group['key'] }}" aria-label="{{ $group['label'] }}">
                                    <h4 class="mb-1.5 text-[10px] font-bold uppercase tracking-wide text-[#a99abb]">{{ $group['label'] }}</h4>
                                    <dl class="grid grid-cols-2 gap-1.5">
                                        @foreach ($group['tags'] as $tag)
                                            <div class="min-w-0 rounded-lg bg-[#302244] px-2 py-1.5 text-[11px]">
                                                <dt class="text-[#b9abca]">{{ $tag['label'] }}</dt>
                                                <dd class="mt-0.5 break-words font-semibold text-[#eee5f5]">{{ $tag['value'] }}</dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                </section>
                            @endforeach
                        </div>
                        <p class="mt-1 text-[11px] leading-4 text-[#b9abca] empty:hidden" data-tags-status aria-live="polite"></p>
                    </section>
                    <section class="rounded-xl border border-[#3c2c53] bg-[#21182f] px-3 py-2.5" aria-label="Thumbnail klipa">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-xs font-bold uppercase tracking-wide text-[#ddd2ea]">Thumbnail klipa</h3>
                            <span class="text-[11px] text-[#a99abb]">Trenutni kadar</span>
                        </div>
                        <div class="relative mt-2 h-[clamp(72px,12vh,120px)] overflow-hidden rounded-lg bg-slate-900">
                            <div data-thumbnail-fallback class="absolute inset-0 flex flex-col items-center justify-center gap-1 bg-gradient-to-br {{ $clip->event->bannerGradient() }} px-3 text-center text-white">
                                <span class="text-xs font-bold">{{ $clip->event->home_team }} – {{ $clip->event->away_team }}</span>
                                <span class="text-[11px] text-white/85">{{ $clip->type->label() }}</span>
                            </div>
                            <canvas data-thumbnail-canvas aria-hidden="true" class="hidden h-full w-full object-cover"></canvas>
                            <span class="pointer-events-none absolute inset-0 flex items-center justify-center" aria-hidden="true"><span class="flex h-9 w-9 items-center justify-center rounded-full bg-black/45 text-white"><svg viewBox="0 0 24 24" fill="currentColor" class="ml-0.5 h-4 w-4"><path d="M8 5v14l11-7z"/></svg></span></span>
                        </div>
                    </section>
                </div>
                <div class="grid shrink-0 grid-cols-2 gap-2 border-t border-[#3c2c53] bg-[#130d1f] p-3">
                    <button type="submit" name="decision" value="decline" class="rounded-xl border border-[#7552a6] bg-[#1a1227] px-4 py-2.5 text-sm font-bold text-white transition hover:bg-[#2a1a3e]">× Odbij</button>
                    <button type="submit" name="decision" value="approve" class="rounded-xl bg-[#c8ff45] px-4 py-2.5 text-sm font-bold text-[#171321] shadow-[0_0_18px_rgba(200,255,69,0.18)] transition hover:bg-[#dbff88]">✓ Odobri klip</button>
                </div>
            </form>
        </aside>
    </div>
</div>
