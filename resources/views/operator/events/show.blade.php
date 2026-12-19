@extends('layouts.operator')

@section('content-class', ($event->stream_url || $event->first_half_mp4_url || $event->second_half_mp4_url) ? 'event-detail-content' : '')

@section('content')
@php($isSavedRecording = $event->first_half_mp4_url && $event->first_half_mp4_url === route('operator.events.recording', $event))
@php($initialVideoUrl = $event->first_half_mp4_url ?: ($event->second_half_mp4_url ?: $event->stream_url))
@php($initialVideoKind = $event->first_half_mp4_url || $event->second_half_mp4_url ? 'mp4' : 'hls')
@php($initialVideoOffset = $event->first_half_mp4_url ? 0 : ($event->second_half_mp4_url ? 2700 : 0))
@php($initialMimirPreview = $initialVideoKind === 'hls' && $initialVideoUrl && str_contains($initialVideoUrl, '/live-preview/mimir-'))
@php($firstKickoffSent = $event->streamcut_kickoff_1_sec !== null || $event->streamcut_kickoff_1_utc !== null)
@php($secondKickoffSent = $event->streamcut_kickoff_2_sec !== null || $event->streamcut_kickoff_2_utc !== null)
@if ($errors->any())
    <div role="alert" class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif

<div class="event-detail-grid grid min-w-0 gap-5 md:grid-cols-[minmax(0,7fr)_minmax(260px,3fr)] xl:grid-cols-[minmax(0,7fr)_minmax(320px,3fr)]">
    <div class="event-detail-stream-column min-w-0 space-y-5">
        <section @if ($initialVideoUrl) data-event-editor data-kickoff-at="{{ $event->kickoff_at->toIso8601String() }}" data-source-kind="{{ $initialVideoKind }}" data-source-offset="{{ $initialVideoOffset }}" data-event-id="{{ $event->id }}" data-event-sport="{{ $event->sport->value }}" data-scoreboard-sync-utc="{{ $event->scoreboard_sync_frame_utc?->toIso8601String() }}" data-scoreboard-sync-seconds="{{ $event->scoreboard_sync_seconds ?? '' }}" data-reverb-key="{{ config('broadcasting.connections.reverb.key') }}" data-reverb-host="{{ config('broadcasting.connections.reverb.options.host') }}" data-reverb-port="{{ config('broadcasting.connections.reverb.options.port') }}" data-reverb-scheme="{{ config('broadcasting.connections.reverb.options.scheme') }}" @endif class="event-detail-stream-card overflow-hidden rounded-2xl border border-[#31283e] bg-[#100c1a]/95 shadow-[0_12px_35px_rgba(0,0,0,0.45)]" aria-label="Prenos događaja">
            @if ($initialVideoUrl)
                <div data-editor-body class="relative">
                    <div class="event-detail-video-frame relative m-3 aspect-video overflow-hidden rounded-xl border border-[#4b405b] bg-black shadow-[0_0_0_4px_rgba(8,6,14,0.75),0_0_22px_rgba(143,81,207,0.22)]">
                        <video data-event-video @if ($initialVideoKind === 'hls') data-hls-url="{{ $initialVideoUrl }}" @else src="{{ $initialVideoUrl }}" controls @endif @if ($initialMimirPreview) style="display: none" @endif class="absolute inset-0 h-full w-full object-contain" autoplay playsinline preload="metadata"></video>
                        <div data-preview-waiting style="display: {{ $initialMimirPreview ? 'flex' : 'none' }}" class="h-full w-full flex-col items-center justify-center gap-3 px-6 text-center text-white">
                            <p class="text-lg font-semibold">Čekamo novi prenos</p>
                            <p class="max-w-sm text-sm text-[#a9bcda]">Video će se pojaviti čim stignu novi segmenti.</p>
                        </div>
                    </div>
                    <details data-source-selector class="absolute right-6 top-6 z-50 text-xs">
                        <summary class="flex min-h-8 cursor-pointer list-none items-center gap-2 rounded-lg border border-[#544363] bg-[#171120]/90 px-2.5 font-semibold text-[#d5ff62] shadow-lg backdrop-blur-sm transition hover:border-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45] [&::-webkit-details-marker]:hidden">
                            <span>Izvor:</span><span data-selected-source class="max-w-28 truncate text-white">{{ $initialVideoKind === 'hls' ? 'Uživo' : ($initialVideoOffset === 0 ? ($isSavedRecording ? 'Sačuvani snimak' : 'Prvo poluvreme') : 'Drugo poluvreme') }}</span><span aria-hidden="true" class="ml-auto text-[#c8ff45]">⌄</span>
                        </summary>
                        <div class="absolute right-0 top-full mt-2 w-48 rounded-xl border border-[#5a466e] bg-[#21182f] p-1.5 shadow-[0_16px_36px_rgba(0,0,0,0.55)]" role="group" aria-label="Izvor videa">
                            @foreach (['first_half_mp4_url' => [$isSavedRecording ? 'Sačuvani snimak' : 'Prvo poluvreme', 0], 'second_half_mp4_url' => ['Drugo poluvreme', 2700]] as $field => [$label, $offset])
                                @if ($event->{$field})<button type="button" data-video-source data-url="{{ $event->{$field} }}" data-kind="mp4" data-offset="{{ $offset }}" aria-pressed="{{ $initialVideoUrl === $event->{$field} && $initialVideoOffset === $offset ? 'true' : 'false' }}" class="block w-full rounded-lg px-3 py-2 text-left text-xs font-semibold text-[#f5f1fa] transition hover:bg-[#42305c] focus:bg-[#42305c] focus:outline-none aria-pressed:bg-[#c8ff45] aria-pressed:text-[#171321]">{{ $label }}</button>@endif
                            @endforeach
                            @if ($event->stream_url)<button type="button" data-video-source data-url="{{ $event->stream_url }}" data-kind="hls" data-offset="0" aria-pressed="{{ $initialVideoKind === 'hls' ? 'true' : 'false' }}" class="block w-full rounded-lg px-3 py-2 text-left text-xs font-semibold text-[#f5f1fa] transition hover:bg-[#42305c] focus:bg-[#42305c] focus:outline-none aria-pressed:bg-[#c8ff45] aria-pressed:text-[#171321]">Uživo</button>@endif
                        </div>
                    </details>
                    <div class="space-y-4 px-5 py-4">
                        <div data-match-timeline class="match-timeline rounded-xl border border-[#41334f] bg-[#171120] px-4 py-3.5 shadow-[inset_0_1px_0_rgba(255,255,255,0.04),0_0_20px_rgba(129,47,195,0.08)]" @if ($initialVideoKind === 'mp4') hidden @endif>
                            <div class="flex flex-wrap items-center justify-between gap-3 2xl:grid 2xl:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]" style="margin-bottom: 10px">
                                <div class="flex flex-wrap items-center gap-3 lg:flex-nowrap lg:justify-self-start">
                                    <button data-go-live type="button" aria-label="Idi uživo" title="Idi uživo" class="inline-flex items-center gap-1.5 rounded-md border border-rose-400/40 bg-rose-400/10 px-2.5 py-1 text-[10px] font-bold tracking-[0.1em] text-rose-200 hover:bg-rose-400/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-300"><span aria-hidden="true" class="relative flex h-3.5 w-3.5 items-center justify-center"><span class="absolute h-3 w-3 rounded-full border border-rose-400/80"></span><span class="h-1.5 w-1.5 rounded-full bg-rose-400"></span></span>LIVE</button>
                                    <button data-send-kickoff data-url="{{ route('operator.events.streamcut-kickoff', $event) }}" data-csrf="{{ csrf_token() }}" data-period="{{ ! $firstKickoffSent ? 1 : 2 }}" type="button" aria-label="{{ $secondKickoffSent ? 'Oba kickoffa su poslata' : (! $firstKickoffSent ? 'Pošalji kickoff prvog poluvremena' : 'Pošalji kickoff drugog poluvremena') }}" title="{{ $secondKickoffSent ? 'Oba kickoffa su poslata' : (! $firstKickoffSent ? 'Pošalji kickoff prvog poluvremena' : 'Pošalji kickoff drugog poluvremena') }}" @disabled(! $event->streamcut_start_job_id || $secondKickoffSent) class="inline-flex min-w-[64px] items-center justify-center rounded-md border border-[#c8ff45]/50 bg-[#c8ff45]/15 px-2.5 py-1 text-[10px] font-bold tracking-[0.1em] text-[#d5ff62] transition hover:bg-[#c8ff45] hover:text-[#171321] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45] disabled:cursor-not-allowed disabled:opacity-45">ZERO</button>
                                    <button data-scoreboard-sync data-url="{{ route('operator.events.scoreboard-sync', $event) }}" data-csrf="{{ csrf_token() }}" type="button" aria-label="Sinhronizuj vreme sa semaforom" title="Sinhronizuj vreme sa semaforom" class="inline-flex min-w-[64px] items-center justify-center rounded-md border border-sky-400/50 bg-sky-400/10 px-2.5 py-1 text-[10px] font-bold tracking-[0.1em] text-sky-100 transition hover:bg-sky-400 hover:text-[#171321] focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300 disabled:cursor-not-allowed disabled:opacity-45">sin.time</button>
                                    <span data-kickoff-status role="status" class="sr-only">@if(! $event->streamcut_start_job_id)Automatski posao nije pokrenut. Ručni rez je moguć uz aktivan video.@elseif($secondKickoffSent)Oba početka su poslata.@else Trenutni kadar prenosa @endif</span>
                                    <span data-scoreboard-sync-status role="status" class="text-[10px] text-sky-100" aria-live="polite"></span>
                                </div>
                                <div class="order-3 flex w-full flex-wrap items-center justify-center gap-2 lg:order-none lg:w-auto lg:flex-nowrap lg:justify-self-center">
                                <div role="group" aria-label="Vrati prenos" class="flex items-center justify-center gap-1.5 sm:justify-end">
                                    @foreach ([5, 10, 30] as $seconds)
                                        <button data-match-step="-{{ $seconds }}" type="button" aria-label="Vrati prenos {{ $seconds }} sekundi" disabled class="rounded-md border border-[#695581] bg-[#241b35] px-2.5 py-1.5 font-mono text-xs font-semibold tabular-nums text-white transition hover:border-[#c8ff45] hover:bg-[#332444] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45] disabled:cursor-not-allowed disabled:opacity-40">−{{ $seconds }}</button>
                                    @endforeach
                                </div>
                                <button data-match-play type="button" aria-label="Pusti prenos" disabled class="min-w-24 rounded-md border border-[#c8ff45]/55 bg-[#c8ff45]/15 px-3 py-1.5 text-xs font-bold text-[#d5ff62] transition hover:bg-[#c8ff45] hover:text-[#171321] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45] disabled:cursor-not-allowed disabled:opacity-40"><span data-match-play-label>Play</span></button>
                                <div role="group" aria-label="Pomeri prenos unapred" class="flex items-center justify-center gap-1.5 sm:justify-start">
                                    @foreach ([5, 10, 30] as $seconds)
                                        <button data-match-step="{{ $seconds }}" type="button" aria-label="Pomeri prenos {{ $seconds }} sekundi unapred" disabled class="rounded-md border border-[#695581] bg-[#241b35] px-2.5 py-1.5 font-mono text-xs font-semibold tabular-nums text-white transition hover:border-[#c8ff45] hover:bg-[#332444] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45] disabled:cursor-not-allowed disabled:opacity-40">+{{ $seconds }}</button>
                                    @endforeach
                                </div>
                                </div>
                                <div class="ml-auto flex items-center justify-center gap-3 text-right sm:justify-end lg:ml-0 lg:justify-self-end">
                                    <select data-match-speed aria-label="Brzina prenosa" class="h-8 w-12 shrink-0 rounded-md border border-[#695581] bg-[#241b35] px-1 font-mono text-xs font-bold text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]">
                                        @foreach ([1, 2, 3, 4] as $speed)
                                            <option value="{{ $speed }}">{{ $speed }}×</option>
                                        @endforeach
                                    </select>
                                    <div role="group" aria-label="Zvuk prenosa" class="group relative flex items-center">
                                        <button data-match-mute type="button" aria-label="Isključi zvuk" aria-pressed="true" title="Isključi zvuk" class="flex h-8 w-8 items-center justify-center rounded-md border border-[#695581] bg-[#241b35] text-white transition hover:border-[#c8ff45] hover:bg-[#332444] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]">
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="h-4 w-4"><path d="M4 9v6h4l5 4V5L8 9H4Z"/><path data-volume-wave d="M16 9a4 4 0 0 1 0 6m2-9a8 8 0 0 1 0 12"/><path data-volume-slash class="hidden" d="m16 9 5 6m0-6-5 6"/></svg>
                                        </button>
                                        <div class="absolute bottom-full right-0 z-20 hidden rounded-md border border-[#695581] bg-[#241b35] px-3 py-2 shadow-lg group-hover:flex group-focus-within:flex">
                                            <input data-match-volume type="range" min="0" max="100" value="30" aria-label="Jačina zvuka prenosa" class="w-24 accent-[#c8ff45]">
                                        </div>
                                    </div>
                                    <span><span class="block text-[9px] font-bold uppercase tracking-[0.13em] text-[#8fa5c8]">Pozicija</span><span data-match-current class="font-mono text-xs font-bold tabular-nums text-white">--:--</span></span><span class="h-8 w-px bg-white/10"></span><span><span data-match-live-label class="block text-[9px] font-bold uppercase tracking-[0.13em] text-[#8fa5c8]">Uživo</span><span data-match-live class="font-mono text-xs font-bold tabular-nums text-[#a8c9ff]">--:--</span></span>
                                </div>
                            </div>
                            <div data-match-ruler class="pointer-events-none relative z-10 h-0 font-mono text-[10px] tabular-nums text-[#a8bdd9]"></div>
                            <div data-match-track class="relative h-[54px] cursor-pointer rounded-md bg-[#0b172b] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#8db6ff]" role="slider" tabindex="0" aria-label="Vremenska linija utakmice" aria-valuemin="0" aria-valuemax="90" aria-valuenow="0">
                                <div data-match-grid class="pointer-events-none absolute inset-0 z-[2]"></div>
                                <div class="pointer-events-none absolute inset-x-0 top-[17px] h-5 rounded bg-[#233956] shadow-[inset_0_1px_3px_rgba(0,0,0,0.4)]"></div>
                                <div data-match-dvr class="pointer-events-none absolute top-[17px] z-[3] h-5 rounded border border-[#79acff]/50 bg-gradient-to-r from-[#3464ad] to-[#4c82d0] shadow-[0_0_14px_rgba(92,150,243,0.25)]"></div>
                                <div data-match-playhead class="pointer-events-none absolute inset-y-1 z-10 w-[2px] bg-white shadow-[0_0_8px_rgba(255,255,255,0.7)]"><span class="absolute -left-[4px] -top-1 h-[10px] w-[10px] rotate-45 rounded-[1px] bg-white"></span></div>
                                @foreach ($timelineClips as $clip)
                                    @php($markerPayload = $clip->streamcutHighlight?->payload)
                                    @php($markerStartEpoch = ($markerPayload['inUtc'] ?? null) ? \Carbon\CarbonImmutable::parse($markerPayload['inUtc'])->getTimestampMs() : ($clip->source_video_url === $event->stream_url && $clip->cut_end_epoch_milliseconds !== null && $clip->cut_in_milliseconds !== null && $clip->cut_out_milliseconds !== null ? $clip->cut_end_epoch_milliseconds - $clip->cut_out_milliseconds + $clip->cut_in_milliseconds : ($clip->source_video_url === $event->stream_url && $clip->occurred_at && $clip->cut_in_seconds !== null && $clip->cut_out_seconds !== null ? ($clip->occurred_at->getTimestamp() - $clip->cut_out_seconds + $clip->cut_in_seconds) * 1000 : null)))
                                    @php($markerEndEpoch = ($markerPayload['outUtc'] ?? null) ? \Carbon\CarbonImmutable::parse($markerPayload['outUtc'])->getTimestampMs() : ($clip->source_video_url === $event->stream_url && $clip->cut_end_epoch_milliseconds !== null ? $clip->cut_end_epoch_milliseconds : ($clip->source_video_url === $event->stream_url && $clip->occurred_at && $clip->cut_out_seconds !== null ? $clip->occurred_at->getTimestampMs() : null)))
                                    @php($markerMinute = $clip->minute ?? max(0, intdiv(($markerStartEpoch ? intdiv($markerStartEpoch, 1000) : ($clip->occurred_at?->getTimestamp() ?? ($event->kickoff_at->getTimestamp() + ($clip->cut_in_seconds ?? 0)))) - $event->kickoff_at->getTimestamp(), 60)))
                                    @php($markerHls = $clip->video_path && str_ends_with($clip->video_path, '.m3u8'))
                                    @php($markerArchiveUrl = $clip->video_path && (str_starts_with($clip->video_path, 'approved-clips/') || str_starts_with($clip->video_path, 'final_highlights/')) ? ($markerHls ? route('operator.clips.video.hls', [$clip, 'index.m3u8']) : route('operator.clips.video', $clip)) : '')
                                    <button type="button" data-match-marker data-pivot-ms="{{ $clip->pivot_milliseconds ?? '' }}" data-clip-id="{{ $clip->id }}" data-minute="{{ $markerMinute }}" data-start-epoch="{{ $markerStartEpoch ?? '' }}" data-end-epoch="{{ $markerEndEpoch ?? '' }}" data-seconds="{{ $clip->cut_in_milliseconds !== null ? $clip->cut_in_milliseconds / 1000 : ($clip->cut_in_seconds ?? '') }}" data-cut-out="{{ $clip->cut_out_milliseconds !== null ? $clip->cut_out_milliseconds / 1000 : ($clip->cut_out_seconds ?? '') }}" data-duration="{{ $clip->duration_seconds }}" data-approved="{{ $clip->status === \App\ClipStatus::Approved ? '1' : '0' }}" data-source-url="{{ $clip->source_video_url ?? '' }}" data-archive-url="{{ $markerArchiveUrl }}" data-archive-hls="{{ $markerHls ? '1' : '0' }}" style="display:none;pointer-events:none" tabindex="-1" aria-hidden="true" title="{{ $markerMinute }}' · {{ $clip->typeLabel() }} · {{ $clip->status->label() }}" aria-label="{{ $markerMinute }}. minut: {{ $clip->typeLabel() }}, {{ $clip->status->label() }}" class="absolute top-[11px] z-20 flex h-8 w-5 -translate-x-1/2 items-center justify-center focus:outline-none focus-visible:ring-2 focus-visible:ring-white"><span class="h-3 w-3 rotate-45 rounded-[2px] {{ $clip->status === \App\ClipStatus::Pending ? 'bg-amber-400' : 'bg-emerald-400' }} ring-[3px] ring-[#0b172b]"></span></button>
                                @endforeach
                            </div>
                            <p data-match-notice role="status" hidden class="mt-2 text-xs text-amber-200"></p>
                        </div>
                    <div class="fine-cut relative rounded-xl border border-white/10 bg-[#171120] px-4 py-4 text-white shadow-[inset_0_1px_0_rgba(255,255,255,0.04),0_0_24px_rgba(137,57,204,0.1)]" style="padding-top: 8px">
                        <div class="relative mb-4 flex items-center gap-2 overflow-x-auto whitespace-nowrap pb-1" style="top: 10px">
                            <div role="group" aria-label="Veličina prikaza" class="inline-flex shrink-0 rounded-md border border-white/15 bg-[#0b172b] p-0.5"><button data-fine-zoom="30" type="button" aria-pressed="false" class="rounded px-1.5 py-1 font-mono text-[10px] text-[#b8cbe8] hover:text-white aria-pressed:bg-[#315fae] aria-pressed:text-white">30s</button><button data-fine-zoom="60" type="button" aria-pressed="true" class="rounded px-1.5 py-1 font-mono text-[10px] text-[#b8cbe8] hover:text-white aria-pressed:bg-[#315fae] aria-pressed:text-white">60s</button><button data-fine-zoom="120" type="button" aria-pressed="false" class="rounded px-1.5 py-1 font-mono text-[10px] text-[#b8cbe8] hover:text-white aria-pressed:bg-[#315fae] aria-pressed:text-white">120s</button></div>
                            <div class="mx-auto flex shrink-0 scale-[1.05] items-center justify-center gap-2.5">
                                <button data-mark-in type="button" aria-label="Postavi početak reza na trenutni kadar" title="Postavi početak reza (Q)" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-[#594676] bg-[#241b35] px-2 py-1 font-mono text-[10px] font-semibold tabular-nums text-[#d5ff62] transition hover:border-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="h-3.5 w-3.5"><path d="M5 21V4m0 0c3-2 5 2 8 0s5-1 6-1v10c-2 0-4-1-6 1s-5-2-8 0"/></svg><span class="text-[#a8bdd9]">(IN)</span><span data-fine-cut-in-label>--:--</span></button>
                                <div role="group" aria-label="Pomeri početak" class="flex items-center gap-0.5"><button data-nudge="in:-5" type="button" class="rounded border border-white/20 bg-white/5 px-1.5 py-0.5 text-[10px] font-mono hover:bg-white/10">−5s</button><button data-nudge="in:-1" type="button" class="rounded border border-white/20 bg-white/5 px-1.5 py-0.5 text-[10px] font-mono hover:bg-white/10">−1s</button><button data-nudge="in:-0.02" type="button" title="Jedan kadar unazad" class="rounded border border-white/20 bg-white/5 px-1.5 py-0.5 text-[10px] font-mono hover:bg-white/10">−1f</button><button data-nudge="in:0.02" type="button" title="Jedan kadar unapred" class="rounded border border-white/20 bg-white/5 px-1.5 py-0.5 text-[10px] font-mono hover:bg-white/10">+1f</button><button data-nudge="in:1" type="button" class="rounded border border-white/20 bg-white/5 px-1.5 py-0.5 text-[10px] font-mono hover:bg-white/10">+1s</button></div>
                                <button data-fine-play type="button" aria-label="Pusti prenos" title="Pusti prenos" class="fine-play flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-[#c8ff45]/55 bg-[#c8ff45]/15 text-[#d5ff62] transition hover:bg-[#c8ff45] hover:text-[#1b1325] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#d5ff62]"><svg data-play-icon viewBox="0 0 24 24" fill="currentColor" class="h-3.5 w-3.5" aria-hidden="true"><path d="m8 5 11 7-11 7V5Z"/></svg><svg data-pause-icon viewBox="0 0 24 24" fill="currentColor" class="hidden h-3.5 w-3.5" aria-hidden="true"><path d="M6 5h4v14H6zm8 0h4v14h-4z"/></svg></button>
                                <div role="group" aria-label="Pomeri kraj" class="flex items-center gap-0.5"><button data-nudge="out:-1" type="button" class="rounded border border-white/20 bg-white/5 px-1.5 py-0.5 text-[10px] font-mono hover:bg-white/10">−1s</button><button data-nudge="out:-0.02" type="button" title="Jedan kadar unazad" class="rounded border border-white/20 bg-white/5 px-1.5 py-0.5 text-[10px] font-mono hover:bg-white/10">−1f</button><button data-nudge="out:0.02" type="button" title="Jedan kadar unapred" class="rounded border border-white/20 bg-white/5 px-1.5 py-0.5 text-[10px] font-mono hover:bg-white/10">+1f</button><button data-nudge="out:1" type="button" class="rounded border border-white/20 bg-white/5 px-1.5 py-0.5 text-[10px] font-mono hover:bg-white/10">+1s</button><button data-nudge="out:5" type="button" class="rounded border border-white/20 bg-white/5 px-1.5 py-0.5 text-[10px] font-mono hover:bg-white/10">+5s</button></div>
                                <button data-mark-pivot type="button" title="Označi pivot (C)" class="shrink-0 rounded-lg border border-amber-300/50 bg-amber-300/10 px-2 py-1 font-mono text-[10px] font-semibold text-amber-200 hover:bg-amber-300/20">PIVOT <span data-fine-pivot-label>--:--</span></button>
                                <button data-mark-out type="button" aria-label="Postavi kraj reza na trenutni kadar" title="Postavi kraj reza (E)" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-[#594676] bg-[#241b35] px-2 py-1 font-mono text-[10px] font-semibold tabular-nums text-[#d5ff62] transition hover:border-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="h-3.5 w-3.5"><path d="M5 21V4m0 0c3-2 5 2 8 0s5-1 6-1v10c-2 0-4-1-6 1s-5-2-8 0"/></svg><span class="text-[#a8bdd9]">(OUT)</span><span data-fine-cut-out-label>--:--</span></button>
                            </div>
                            <span data-fine-window-label class="shrink-0 rounded-lg border border-[#594676] bg-[#241b35] px-2 py-1 font-mono text-[10px] font-semibold tabular-nums text-[#d5ff62]">--:-- – --:--</span>
                        </div>
                        <div data-fine-ruler class="pointer-events-none relative z-10 h-0 font-mono text-[10px] tabular-nums text-[#a8bdd9]"></div>
                        <div data-fine-track class="relative h-[74px] touch-none cursor-crosshair rounded-md bg-[#0b172b]" aria-label="Precizna vremenska linija reza">
                            <div data-fine-grid class="pointer-events-none absolute inset-0 z-[2]"></div>
                            <div class="pointer-events-none absolute inset-x-0 top-[19px] h-9 rounded border border-white/10 bg-[#233956] shadow-[inset_0_1px_3px_rgba(0,0,0,0.4)]"></div>
                            <div data-fine-selection hidden class="pointer-events-none absolute bottom-[14px] top-[14px] z-[3] rounded-sm border border-emerald-300/70 bg-gradient-to-r from-emerald-500/35 to-emerald-400/45 shadow-[0_0_18px_rgba(52,211,153,0.18)]"></div>
                            <div data-fine-pivot hidden aria-hidden="true" class="pointer-events-none absolute inset-y-1 w-[2px] shadow-[0_0_8px_rgba(252,211,77,0.8)]" style="z-index:30;background:#fbbf24"><span style="position:absolute;top:0;left:50%;transform:translateX(-50%);border-radius:4px;background:#fbbf24;color:#171321;padding:2px 5px;font:bold 11px/14px ui-monospace,monospace">P</span></div>
                            <div data-fine-playhead class="pointer-events-none absolute inset-y-1 z-10 w-[2px] bg-white shadow-[0_0_8px_rgba(255,255,255,0.7)]"><span class="absolute -left-[4px] -top-1 h-[10px] w-[10px] rotate-45 rounded-[1px] bg-white"></span></div>
                            <button data-fine-in hidden type="button" aria-label="Pomerite početak klipa" class="absolute top-[13px] z-20 h-12 w-5 -translate-x-1/2 cursor-ew-resize rounded border border-emerald-200 bg-emerald-400 text-[10px] font-bold text-[#063b31] shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-white">I</button>
                            <button data-fine-out hidden type="button" aria-label="Pomerite kraj klipa" class="absolute top-[13px] z-20 h-12 w-5 -translate-x-1/2 cursor-ew-resize rounded border border-emerald-200 bg-emerald-400 text-[10px] font-bold text-[#063b31] shadow-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-white">O</button>
                        </div>
                    </div>
                        <p data-stream-status role="status" class="sr-only">Povezivanje sa prenosom…</p>
                    </div>
                    <dialog data-archived-clip-dialog class="m-auto w-[min(90vw,880px)] max-w-none rounded-lg border border-[#314460] bg-[#0e1b32] p-0 text-white shadow-2xl backdrop:bg-slate-950/80">
                        <div class="flex items-center justify-between border-b border-white/10 px-4 py-3"><h3 class="text-xs font-bold uppercase tracking-[0.13em]">Sačuvani klip</h3><button data-close-archived-clip type="button" class="rounded border border-white/20 px-2.5 py-1 text-xs hover:bg-white/10" aria-label="Zatvori sačuvani klip">Zatvori</button></div>
                        <video data-archived-clip-video class="aspect-video w-full bg-black" controls playsinline preload="metadata"></video>
                    </dialog>
                </div>
            @else
                <div class="flex aspect-video flex-col items-center justify-center gap-3 px-6 text-center"><span class="text-4xl text-[#9cb8e7]">▶</span><p class="font-semibold text-white">Video još nije dostupan</p><p class="max-w-sm text-sm text-[#9cb0d0]">Povežite MP4 snimak ili HLS izvor za ovaj događaj.</p></div>
            @endif
        </section>

    </div>

    <div class="event-detail-sidebar min-w-0 self-start space-y-5 md:space-y-0 md:gap-5">
        <header class="relative flex min-w-0 shrink-0 flex-col items-center justify-center gap-2 px-2 py-2 text-white">
            <h1 class="grid w-full min-w-0 grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 px-8 text-xs font-bold">
                <span class="flex min-w-0 items-center justify-end gap-2">
                    <span class="min-w-0 truncate text-right" title="{{ $event->home_team }}">{{ $event->home_team }}</span>
                    @if ($event->homeClubLogoUrl())<img src="{{ $event->homeClubLogoUrl() }}" alt="" class="size-11 shrink-0 object-contain">@endif
                </span>
                <span data-event-live-score data-url="{{ route('operator.events.live-score', $event) }}" class="shrink-0 rounded-md border border-white/15 bg-white/5 px-2 py-1 font-mono text-sm font-bold tabular-nums text-[#d5ff62]" aria-label="Rezultat" aria-live="polite">{{ $liveScore['home'] }}:{{ $liveScore['away'] }}</span>
                <span class="flex min-w-0 items-center gap-2">
                    @if ($event->awayClubLogoUrl())<img src="{{ $event->awayClubLogoUrl() }}" alt="" class="size-11 shrink-0 object-contain">@endif
                    <span class="min-w-0 truncate" title="{{ $event->away_team }}">{{ $event->away_team }}</span>
                </span>
            </h1>
            <button type="button" data-open-modal="edit-event-{{ $event->id }}-modal" aria-label="Uredi event" title="Uredi event" class="absolute right-0 top-0 flex size-8 items-center justify-center rounded-lg border border-white/15 bg-[#1b1429]/80 text-[#c9bedb] transition hover:border-[#d5ff62]/60 hover:text-[#d5ff62] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#d5ff62]"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4" aria-hidden="true"><path d="m15 5 4 4M4 20l4.5-1 11-11a2.12 2.12 0 0 0-3-3l-11 11L4 20Z"/></svg></button>
        </header>
        @if ($initialVideoUrl)
            <section class="rounded-xl border border-[#40334f] bg-[linear-gradient(125deg,#1b1429,#120e1d)] p-4 text-white shadow-[0_12px_30px_rgba(0,0,0,0.3)]" aria-label="Ručni rez klipa">
                <form data-manual-clip-form method="POST" action="{{ route('operator.events.clips.store', $event) }}" class="manual-clip-form space-y-3">
                    @csrf
                    <input data-replace-clip-input type="hidden" name="replace_clip_id" value="">
                    <input data-edit-method type="hidden" name="_method" value="PATCH" disabled>
                    <input data-edit-decision type="hidden" name="decision" value="approve" disabled>
                    <input data-cut-in-input type="hidden" name="cut_in_seconds" value="{{ old('cut_in_seconds') }}">
                    <input data-cut-out-input type="hidden" name="cut_out_seconds" value="{{ old('cut_out_seconds') }}">
                    <input data-cut-in-milliseconds-input type="hidden" name="cut_in_milliseconds" value="{{ old('cut_in_milliseconds') }}">
                    <input data-cut-out-milliseconds-input type="hidden" name="cut_out_milliseconds" value="{{ old('cut_out_milliseconds') }}">
                    <input data-cut-end-epoch-milliseconds-input type="hidden" name="cut_end_epoch_milliseconds" value="{{ old('cut_end_epoch_milliseconds') }}">
                    <input data-pivot-input type="hidden" name="pivot_milliseconds" value="{{ old('pivot_milliseconds') }}">
                    <input data-occurred-at-input type="hidden" name="occurred_at" value="{{ old('occurred_at') }}">
                    <input data-synced-minute-input type="hidden" name="minute" value="{{ old('minute') }}">
                    <input data-source-video-input type="hidden" name="source_video_url" value="{{ old('source_video_url', $initialVideoUrl) }}">
                    <div class="grid grid-cols-2 gap-3">
                        <label class="min-w-0 space-y-1 text-xs font-semibold text-[#d9d0e5]">Tip<select name="type" required class="w-full min-w-0 rounded-lg border border-[#544363] bg-[#251c34] px-2 py-2 text-sm text-white focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/20">@foreach ($clipTypes as $type)<option value="{{ $type->value }}" @selected(old('type') === $type->value)>{{ $type->label() }}</option>@endforeach</select></label>
                        <label class="min-w-0 space-y-1 text-xs font-semibold text-[#d9d0e5]">Tim<select data-manual-team name="team_name" required class="w-full min-w-0 rounded-lg border border-[#544363] bg-[#251c34] px-2 py-2 text-sm text-white focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/20"><option value="{{ $event->home_team }}" @selected(old('team_name') === $event->home_team)>{{ $event->home_team }}</option><option value="{{ $event->away_team }}" @selected(old('team_name') === $event->away_team)>{{ $event->away_team }}</option></select></label>
                    </div>
                    <div data-manual-player-combobox class="relative">
                        <label for="event-{{ $event->id }}-player" class="mb-1 block text-xs font-semibold text-[#d9d0e5]">Igrač</label>
                        <input id="event-{{ $event->id }}-player" data-manual-player data-players-url="{{ route('operator.events.players', $event) }}" name="player_name" type="text" maxlength="255" value="{{ old('player_name') }}" placeholder="Izaberite igrača iz tima (opciono)" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="event-{{ $event->id }}-players" class="w-full rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2 text-sm text-white placeholder:text-[#9d92ad] focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/20">
                        <div data-manual-player-options id="event-{{ $event->id }}-players" role="listbox" hidden class="absolute left-0 right-0 top-full z-50 mt-1 max-h-56 overflow-y-auto rounded-xl border border-[#5a466e] bg-[#21182f] p-1.5 shadow-[0_16px_36px_rgba(0,0,0,0.55)]"></div>
                    </div>
                    <p data-manual-player-status role="status" class="text-xs text-[#b9abca] empty:hidden"></p>
                    @php($selectedManualRating = (int) old('rating', 5))
                    <div class="space-y-2.5">
                        <fieldset class="min-w-0 rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2">
                            <legend class="px-1 text-xs font-semibold text-[#d9d0e5]">Ocena <span data-manual-rating-count class="ml-1 font-normal text-[#b9abca]">{{ $selectedManualRating }}/10</span></legend>
                            <div data-manual-rating-stars class="flex w-full max-w-md flex-nowrap items-center justify-between gap-1">
                                @for ($i = 1; $i <= 10; $i++)
                                    <span class="relative shrink-0">
                                        <input type="radio" name="rating" id="event-{{ $event->id }}-rating-{{ $i }}" value="{{ $i }}" class="peer sr-only" aria-label="{{ $i }} od 10 zvezdica" @checked($selectedManualRating === $i) required>
                                        <label for="event-{{ $event->id }}-rating-{{ $i }}" data-manual-rating-star="{{ $i }}" class="block size-5 cursor-pointer transition-colors peer-focus-visible:rounded peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-[#c8ff45] sm:size-6 {{ $i <= $selectedManualRating ? 'text-[#c8ff45]' : 'text-[#756584]' }}"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" class="size-full"><path d="m12 2 3.09 6.26L22 9.27l-5 4.87L18.18 21 12 17.77 5.82 21 7 14.14 2 9.27l6.91-1.01L12 2Z" /></svg></label>
                                    </span>
                                @endfor
                            </div>
                        </fieldset>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="flex min-w-0 items-center justify-between gap-2 rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2">
                                <span class="text-[11px] font-semibold text-[#d9d0e5]">Prenos</span>
                                <output data-manual-stream-minute class="font-mono text-base font-bold tabular-nums text-[#c8ff45]" aria-live="off">—</output>
                            </div>
                            <div class="flex min-w-0 items-center justify-between gap-2 rounded-lg border border-sky-400/30 bg-sky-400/10 px-3 py-2">
                                <span class="text-[11px] font-semibold text-sky-100">Semafor</span>
                                <output data-scoreboard-minute class="font-mono text-base font-bold tabular-nums text-sky-100" aria-live="off">—</output>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-white/10 pt-3"><p data-cut-summary class="flex flex-wrap items-center gap-2 text-xs text-[#b9afc9]"><span data-cut-duration hidden class="inline-flex items-center rounded-lg border border-[#c8ff45]/55 bg-[#c8ff45]/15 px-3 py-1.5 shadow-[0_0_14px_rgba(200,255,69,0.12)]"><strong data-cut-duration-value class="font-mono text-[13.3px] font-bold tabular-nums text-[#c8ff45]"></strong></span><span data-cut-message>Označite obe tačke na prenosu.</span></p><div class="flex items-center gap-2"><kbd class="hidden rounded border border-white/15 px-2 py-1 text-[10px] text-[#b9afc9] sm:inline">Ctrl+S</kbd><button data-submit-cut type="submit" disabled class="w-full rounded-lg bg-[#c8ff45] px-5 py-2 text-sm font-bold text-[#1b1325] shadow-[0_0_18px_rgba(200,255,69,0.18)] transition hover:bg-[#dcff84] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45] disabled:cursor-not-allowed disabled:bg-[#514465] disabled:text-[#b9afc9] disabled:shadow-none 2xl:w-auto">Sačuvaj odobren klip</button></div></div>
                </form>
            </section>
        @endif

    <aside class="event-detail-clips min-w-0 overflow-hidden rounded-xl border border-[#40334f] bg-[linear-gradient(145deg,#1b1429,#120e1d)] text-white shadow-[0_12px_30px_rgba(0,0,0,0.3)]" aria-label="Klipovi događaja">
        <div role="tablist" aria-label="Klipovi događaja" class="sticky top-0 z-20 flex gap-1 border-b border-white/10 bg-[#171120] p-2">
            <button id="event-finish-tab" data-clip-panel-tab="finish" type="button" role="tab" aria-selected="true" aria-controls="event-finish-panel" class="rounded-lg bg-[#c8ff45] px-3 py-2 text-xs font-bold text-[#171321] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]">Finish <span data-clip-panel-count="finish">{{ $approvedClips->count() }}</span></button>
            <button id="event-combo-tab" data-clip-panel-tab="combo" type="button" role="tab" aria-selected="false" aria-controls="event-combo-panel" class="rounded-lg px-3 py-2 text-xs font-bold text-[#b9afc9] hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]">ClipersCombo <span data-clip-panel-count="combo">{{ $pendingCount }}</span></button>
        </div>
        <p data-open-clip-status role="status" hidden class="border-b border-amber-300/20 bg-amber-300/10 px-4 py-2.5 text-xs text-amber-100"></p>
        <div id="event-finish-panel" data-clip-panel="finish" role="tabpanel" aria-labelledby="event-finish-tab">
        @forelse ($approvedClips as $clip)
            @php($posterPath = $clip->posterPath())
            @php($hasPoster = $posterPath && \Illuminate\Support\Facades\Storage::disk('local')->exists($posterPath))
            <div class="flex items-center border-b border-white/10 last:border-0">
            <button data-open-approved-clip data-clip-id="{{ $clip->id }}" data-clip-type="{{ $clip->type->value }}" data-clip-type-label="{{ $clip->type->label() }}" data-clip-team="{{ $clip->team_name }}" data-clip-team-side="{{ $clip->team_name ? $clip->teamSide($clip->team_name) : '' }}" data-clip-player="{{ $clip->player_name }}" data-clip-rating="{{ $clip->rating }}" type="button" class="group grid min-w-0 flex-1 grid-cols-[96px_minmax(0,1fr)_40px] items-center gap-3 py-4 pl-4 pr-2 text-left transition hover:bg-[#332343]/55 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#c8ff45] 2xl:grid-cols-[104px_minmax(0,1fr)_auto]">
                <span class="relative block h-16 overflow-hidden rounded-lg border border-white/10 bg-[linear-gradient(135deg,#32204c,#130e20)]" aria-hidden="true">
                    @if ($hasPoster)
                        <img src="{{ route('operator.clips.poster', $clip) }}" alt="" loading="lazy" class="h-full w-full object-cover transition duration-200 group-hover:scale-105">
                    @else
                        <span class="flex h-full w-full items-center justify-center text-lg text-[#d5ff62]">▶</span>
                    @endif
                    <span class="absolute bottom-1 right-1 rounded bg-black/75 px-1 py-0.5 font-mono text-[10px] font-semibold leading-none text-white">{{ $clip->durationLabel() }}</span>
                </span>
                <span class="block min-w-0">
                    <span class="mb-1 flex min-w-0 items-center gap-1.5">
                        <span class="min-w-0 max-w-full truncate rounded bg-[#c8ff45]/15 px-1.5 py-0.5 text-[10px] font-bold uppercase leading-none text-[#d5ff62]">{{ $clip->typeLabel() }}</span>
                        @if ($clip->rating)<span class="shrink-0 text-[11px] text-[#c8ff45]" title="Ocena {{ $clip->rating }}">★ {{ $clip->rating }}</span>@endif
                    </span>
                    <span class="block truncate text-sm font-bold text-white transition group-hover:text-[#d5ff62]" title="{{ $clip->title() }}">{{ $clip->title() }}</span>
                    <span class="mt-0.5 block truncate text-[11px] text-[#b9afc9]">@if ($clip->minute !== null){{ $clip->minute }}' · @endif{{ $clip->team_name }}</span>
                    @if ($clip->isUnarchivedLiveCut())<span class="mt-0.5 block text-[10px] font-semibold text-amber-300">Video fajl nije sačuvan</span>@endif
                </span>
                <span class="flex h-10 w-10 items-center justify-center rounded-lg border border-[#c8ff45]/30 bg-[#c8ff45]/10 text-[#d5ff62] transition group-hover:border-[#c8ff45] group-hover:bg-[#c8ff45] group-hover:text-[#1b1325] 2xl:w-auto 2xl:gap-1 2xl:px-3" aria-hidden="true"><span class="hidden text-xs font-bold 2xl:inline">Odaberi</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4"><path d="m5 12 14 0m-6-6 6 6-6 6"/></svg></span>
            </button>
            <div class="flex shrink-0 items-center gap-1 pr-3">
                <button data-edit-clip data-clip-title="{{ $clip->title() }}" data-clip-type="{{ $clip->type->value }}" data-clip-type-label="{{ $clip->type->label() }}" data-clip-team="{{ $clip->team_name }}" data-clip-player="{{ $clip->player_name }}" data-clip-rating="{{ $clip->rating }}" data-update-url="{{ route('operator.clips.metadata.update', $clip) }}" data-video-url="{{ $clip->video_path && str_ends_with($clip->video_path, '.mp4') ? route('operator.clips.video', $clip) : (! $clip->video_path && $clip->source_video_url && str_ends_with(strtolower((string) parse_url($clip->source_video_url, PHP_URL_PATH)), '.mp4') ? $clip->source_video_url : '') }}" data-source-offset="{{ ! $clip->video_path ? ($clip->cut_in_seconds ?? 0) : 0 }}" data-duration="{{ $clip->duration_seconds }}" data-pivot-ms="{{ $clip->pivot_milliseconds ?? '' }}" type="button" aria-label="Uredi klip {{ $clip->title() }}" title="Uredi klip" class="flex size-8 items-center justify-center rounded-lg border border-white/20 bg-[#251c34] text-[#d9d0e5] transition hover:border-[#c8ff45] hover:text-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-4" aria-hidden="true"><path d="m15 5 4 4M4 20l4.5-1 11-11a2.12 2.12 0 0 0-3-3l-11 11L4 20Z"/></svg></button>
                <button data-delete-clip data-clip-title="{{ $clip->title() }}" data-delete-url="{{ route('operator.clips.destroy', $clip) }}" type="button" aria-label="Obriši klip {{ $clip->title() }}" title="Obriši klip" class="flex size-8 items-center justify-center rounded-lg border border-rose-400/30 bg-[#251c34] text-rose-300 transition hover:border-rose-400 hover:bg-rose-400/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-400"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-4" aria-hidden="true"><path d="M4 7h16M10 4h4m-8 3 1 13h10l1-13M10 11v6m4-6v6"/></svg></button>
            </div>
            </div>
        @empty
            <div class="px-6 py-12 text-center"><p class="text-sm font-semibold text-white">Još nema odobrenih klipova</p><p class="mt-1 text-xs text-[#b9afc9]">Pojaviće se ovde čim neki klip bude odobren.</p></div>
        @endforelse
        </div>
        <div id="event-combo-panel" data-clip-panel="combo" role="tabpanel" aria-labelledby="event-combo-tab" class="hidden" hidden>
            @forelse ($timelineClips->where('status', \App\ClipStatus::Pending)->sortByDesc('occurred_at') as $clip)
                @php($posterPath = $clip->posterPath())
                @php($hasPoster = $posterPath && \Illuminate\Support\Facades\Storage::disk('local')->exists($posterPath))
                <div class="flex items-center border-b border-white/10 last:border-0">
                <a href="{{ route('operator.workspace', ['section' => 'clipers-combo', 'clip' => $clip->id]) }}" @if (filled($clip->streamcutHighlight?->payload['inUtc'] ?? null)) data-open-combo-clip data-clip-id="{{ $clip->id }}" data-context-url="{{ route('operator.clips.context', $clip) }}" data-update-url="{{ route('operator.clips.update', $clip) }}" data-context-original-in="{{ $clip->context_cut_in_seconds ?? $event->fineCutBeforeSeconds() }}" data-clip-type="{{ $clip->type->value }}" data-clip-type-label="{{ $clip->type->label() }}" data-clip-team="{{ $clip->team_name }}" data-clip-team-side="{{ $clip->team_name ? $clip->teamSide($clip->team_name) : '' }}" data-clip-player="{{ $clip->player_name }}" data-clip-rating="{{ $clip->rating }}" @endif class="group grid min-w-0 flex-1 grid-cols-[96px_minmax(0,1fr)_40px] items-center gap-3 py-4 pl-4 pr-2 text-left transition hover:bg-[#332343]/55 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#c8ff45] 2xl:grid-cols-[104px_minmax(0,1fr)_auto]">
                    <span class="relative block h-16 overflow-hidden rounded-lg border border-white/10 bg-[linear-gradient(135deg,#32204c,#130e20)]" aria-hidden="true">
                        @if ($hasPoster)
                            <img src="{{ route('operator.clips.poster', $clip) }}" alt="" loading="lazy" class="h-full w-full object-cover transition duration-200 group-hover:scale-105">
                        @else
                            <span class="flex h-full w-full items-center justify-center text-lg text-[#d5ff62]">▶</span>
                        @endif
                        <span class="absolute bottom-1 right-1 rounded bg-black/75 px-1 py-0.5 font-mono text-[10px] font-semibold leading-none text-white">{{ $clip->durationLabel() }}</span>
                    </span>
                    <span class="block min-w-0">
                        <span class="mb-1 flex min-w-0 items-center gap-1.5">
                            <span class="min-w-0 max-w-full truncate rounded bg-[#c8ff45]/15 px-1.5 py-0.5 text-[10px] font-bold uppercase leading-none text-[#d5ff62]">{{ $clip->typeLabel() }}</span>
                            @if ($clip->rating)<span class="shrink-0 text-[11px] text-[#c8ff45]" title="Ocena {{ $clip->rating }}">★ {{ $clip->rating }}</span>@endif
                        </span>
                        <span class="block truncate text-sm font-bold text-white transition group-hover:text-[#d5ff62]" title="{{ $clip->title() }}">{{ $clip->title() }}</span>
                        <span class="mt-0.5 block truncate text-[11px] text-[#b9afc9]">@if ($clip->minute !== null){{ $clip->minute }}' · @endif{{ $clip->team_name }}</span>
                    </span>
                    <span class="flex h-10 w-10 items-center justify-center rounded-lg border border-[#c8ff45]/30 bg-[#c8ff45]/10 text-[#d5ff62] transition group-hover:border-[#c8ff45] group-hover:bg-[#c8ff45] group-hover:text-[#1b1325] 2xl:w-auto 2xl:gap-1 2xl:px-3" aria-hidden="true"><span class="hidden text-xs font-bold 2xl:inline">Odaberi</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4"><path d="m5 12 14 0m-6-6 6 6-6 6"/></svg></span>
                </a>
                <div class="flex shrink-0 items-center gap-1 pr-3">
                    <button data-edit-clip data-clip-title="{{ $clip->title() }}" data-clip-type="{{ $clip->type->value }}" data-clip-type-label="{{ $clip->type->label() }}" data-clip-team="{{ $clip->team_name }}" data-clip-player="{{ $clip->player_name }}" data-clip-rating="{{ $clip->rating }}" data-update-url="{{ route('operator.clips.metadata.update', $clip) }}" type="button" aria-label="Uredi klip {{ $clip->title() }}" title="Uredi klip" class="flex size-8 items-center justify-center rounded-lg border border-white/20 bg-[#251c34] text-[#d9d0e5] transition hover:border-[#c8ff45] hover:text-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-4" aria-hidden="true"><path d="m15 5 4 4M4 20l4.5-1 11-11a2.12 2.12 0 0 0-3-3l-11 11L4 20Z"/></svg></button>
                    <button data-delete-clip data-clip-title="{{ $clip->title() }}" data-delete-url="{{ route('operator.clips.destroy', $clip) }}" type="button" aria-label="Obriši klip {{ $clip->title() }}" title="Obriši klip" class="flex size-8 items-center justify-center rounded-lg border border-rose-400/30 bg-[#251c34] text-rose-300 transition hover:border-rose-400 hover:bg-rose-400/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-400"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-4" aria-hidden="true"><path d="M4 7h16M10 4h4m-8 3 1 13h10l1-13M10 11v6m4-6v6"/></svg></button>
                </div>
                </div>
            @empty
                <div class="px-6 py-12 text-center"><p class="text-sm font-semibold text-white">Nema klipova na čekanju</p><p class="mt-1 text-xs text-[#b9afc9]">Pristigli klipovi ovog događaja pojaviće se ovde.</p></div>
            @endforelse
        </div>
    </aside>
    <dialog data-clip-metadata-dialog tabindex="-1" class="m-auto max-h-[92vh] w-[min(96vw,1180px)] max-w-none overflow-y-auto rounded-xl border border-[#5a466e] bg-[#171120] p-0 text-white shadow-2xl backdrop:bg-black/75">
        <form data-clip-metadata-form method="POST" class="space-y-2 p-3">
            @csrf
            @method('PATCH')
            <div class="flex items-start justify-between gap-3"><div><h2 class="text-lg font-bold">Uredi klip</h2><p data-clip-metadata-title class="mt-1 text-xs text-[#b9afc9]"></p></div><button data-close-clip-metadata type="button" aria-label="Zatvori" class="rounded-lg p-1 text-[#b9afc9] hover:text-white">✕</button></div>
            <div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_220px]">
                <div class="min-w-0 space-y-2">
                    <video data-metadata-video playsinline preload="metadata" class="aspect-video max-h-[calc(92vh-380px)] w-full rounded-lg border border-[#544363] bg-black object-contain"></video>
                    <div data-metadata-timeline-panel class="space-y-2 rounded-lg border border-[#544363] bg-[#251c34] p-2.5">
                        <div role="group" aria-label="Kontrole klipa" class="flex flex-wrap items-center justify-between gap-1 text-[11px] font-semibold">
                            <div class="flex shrink-0 items-center gap-1">
                                <button data-metadata-mark="in" type="button" title="Q · Obeleži početak" class="shrink-0 rounded-lg border border-white/20 bg-[#171120] px-2 py-1.5 hover:border-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]"><span class="text-[#b9afc9]">IN</span> <span data-metadata-in-label class="font-mono tabular-nums text-white">00:00</span></button>
                                <button data-metadata-pivot type="button" title="C · Obeleži pivot" class="shrink-0 rounded-lg border border-amber-300/40 bg-[#171120] px-2 py-1.5 text-amber-200 hover:bg-amber-300/10 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-300">Pivot <span data-metadata-pivot-label class="font-mono tabular-nums">--:--</span></button>
                            </div>
                            <div role="group" aria-label="Pusti i pomeri klip" class="flex min-w-0 flex-wrap items-center justify-center gap-1">
                                <button data-metadata-step="-2" type="button" aria-label="Vrati 2 sekunde (A)" title="A · −2 sekunde" class="shrink-0 rounded-lg border border-[#80619e] bg-[#171120] px-2.5 py-1.5 text-white hover:border-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]">−2s</button>
                                <button data-metadata-step="-0.02" type="button" aria-label="Vrati 1 kadar (Z)" title="Z · −1 kadar" class="shrink-0 rounded-lg border border-[#80619e] bg-[#171120] px-2.5 py-1.5 text-white hover:border-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]">−1f</button>
                                <button data-metadata-play type="button" aria-keyshortcuts="Space" title="Space · Play/Pauza" class="shrink-0 rounded-lg border border-[#c8ff45] bg-[#c8ff45]/10 px-3.5 py-1.5 font-bold text-[#d5ff62] hover:bg-[#c8ff45]/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]"><span data-metadata-play-label>Play</span></button>
                                <button data-metadata-step="0.02" type="button" aria-label="Pomeri 1 kadar unapred (X)" title="X · +1 kadar" class="shrink-0 rounded-lg border border-[#80619e] bg-[#171120] px-2.5 py-1.5 text-white hover:border-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]">+1f</button>
                                <button data-metadata-step="2" type="button" aria-label="Pomeri 2 sekunde unapred (D)" title="D · +2 sekunde" class="shrink-0 rounded-lg border border-[#80619e] bg-[#171120] px-2.5 py-1.5 text-white hover:border-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]">+2s</button>
                                <div role="group" aria-label="Zvuk klipa" class="ml-1 flex shrink-0 items-center gap-1">
                                    <button data-metadata-mute type="button" aria-label="Isključi zvuk" aria-pressed="true" title="Isključi zvuk" class="flex size-7 items-center justify-center rounded-lg border border-[#80619e] bg-[#171120] text-white hover:border-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" class="size-4"><path d="M4 9v6h4l5 4V5L8 9H4Z"/><path data-metadata-volume-wave d="M16 9a4 4 0 0 1 0 6m2-9a8 8 0 0 1 0 12"/><path data-metadata-volume-slash class="hidden" d="m16 9 5 6m0-6-5 6"/></svg>
                                    </button>
                                    <input data-metadata-volume type="range" min="0" max="100" value="30" aria-label="Jačina zvuka klipa" class="w-12 accent-[#c8ff45]">
                                </div>
                                <div role="group" aria-label="Brzina videa" class="ml-1 flex shrink-0 items-center gap-1 text-[10px]">@foreach ([1, 2, 3, 4] as $speed)<button data-metadata-speed="{{ $speed }}" type="button" aria-pressed="{{ $speed === 1 ? 'true' : 'false' }}" class="rounded border border-white/20 px-2 py-1 font-mono hover:border-[#c8ff45] aria-pressed:border-[#c8ff45] aria-pressed:bg-[#c8ff45] aria-pressed:text-[#171321]">{{ $speed }}×</button>@endforeach</div>
                            </div>
                            <button data-metadata-mark="out" type="button" title="E · Obeleži kraj" class="shrink-0 rounded-lg border border-white/20 bg-[#171120] px-2 py-1.5 hover:border-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]"><span class="text-[#b9afc9]">OUT</span> <span data-metadata-out-label class="font-mono tabular-nums text-white">00:00</span></button>
                        </div>
                        <div data-metadata-timeline class="relative h-10 touch-none rounded-md bg-[#100c1a]" aria-label="Vremenska linija klipa">
                            <div data-metadata-selection class="pointer-events-none absolute inset-y-3 rounded bg-[#8d44cb]/70"></div>
                            <div data-metadata-pivot-marker hidden class="pointer-events-none absolute inset-y-1 z-10 w-0.5 bg-amber-300"></div>
                            <div data-metadata-playhead class="pointer-events-none absolute inset-y-1 z-10 w-0.5 bg-white"></div>
                            <button data-metadata-handle="in" type="button" role="slider" aria-label="Početak reza" class="absolute inset-y-1 z-20 w-3 -translate-x-1/2 cursor-ew-resize rounded bg-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-white"></button>
                            <button data-metadata-handle="out" type="button" role="slider" aria-label="Kraj reza" class="absolute inset-y-1 z-20 w-3 -translate-x-1/2 cursor-ew-resize rounded bg-[#c8ff45] focus:outline-none focus-visible:ring-2 focus-visible:ring-white"></button>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-xs"><span class="font-mono tabular-nums text-[#d9d0e5]"><span data-metadata-current>00:00</span> / <span data-metadata-duration>00:00</span></span><span data-metadata-trim-status role="status" class="ml-auto text-[#b9afc9]"></span></div>
                        <input type="hidden" name="trim_in_seconds" data-metadata-trim-in><input type="hidden" name="trim_out_seconds" data-metadata-trim-out><input type="hidden" name="pivot_milliseconds" data-metadata-pivot-input>
                    </div>
                    <p data-metadata-no-video hidden class="text-sm text-amber-200">Sačuvani MP4 nije dostupan za skraćivanje. Podatke o klipu i dalje možete izmeniti.</p>
                </div>
                <div class="flex flex-col">
                    <div class="space-y-3">
                        <label class="block text-xs font-semibold text-[#d9d0e5]">Tip<select name="type" required class="mt-1 w-full rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2 text-sm text-white focus:border-[#c8ff45] focus:outline-none">@foreach ($clipTypes as $type)<option value="{{ $type->value }}">{{ $type->label() }}</option>@endforeach</select></label>
                        <label class="block text-xs font-semibold text-[#d9d0e5]">Tim<select name="team_name" required class="mt-1 w-full rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2 text-sm text-white focus:border-[#c8ff45] focus:outline-none"><option value="{{ $event->home_team }}">{{ $event->home_team }}</option><option value="{{ $event->away_team }}">{{ $event->away_team }}</option></select></label>
                        <label class="block text-xs font-semibold text-[#d9d0e5]">Igrač<input name="player_name" type="text" maxlength="255" class="mt-1 w-full rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2 text-sm text-white focus:border-[#c8ff45] focus:outline-none"></label>
                        <label class="block text-xs font-semibold text-[#d9d0e5]">Ocena<input name="rating" type="number" min="1" max="10" required class="mt-1 w-full rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2 text-sm text-white focus:border-[#c8ff45] focus:outline-none"></label>
                    </div>
                    <div class="mt-auto flex justify-end gap-2 pt-3"><button data-close-clip-metadata type="button" class="rounded-lg border border-white/20 px-4 py-2 text-sm text-[#d9d0e5]">Otkaži</button><button data-metadata-save type="submit" class="rounded-lg bg-[#c8ff45] px-4 py-2 text-sm font-bold text-[#171321] disabled:opacity-50">Save</button></div>
                </div>
            </div>
            <p data-clip-metadata-error role="alert" hidden class="text-xs text-rose-300"></p>
            <p data-metadata-save-status role="status" hidden class="text-xs text-[#d5ff62]">Čuvam klip bez gubitka kvaliteta…</p>
        </form>
    </dialog>
    </div>
</div>
@include('operator.events._create', ['editingEvent' => $event])
<script defer src="{{ asset('js/event-live-score.js') }}"></script>
@endsection
