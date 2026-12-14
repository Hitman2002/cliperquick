@php
    $editingEvent = $editingEvent ?? null;
    $editing = $editingEvent !== null;
    $suffix = $editing ? (string) $editingEvent->id : 'new';
    $dialogId = $editing ? "edit-event-{$suffix}-modal" : 'create-event-modal';
    $formKey = $editing ? "edit-{$suffix}" : 'create';
    $formHasErrors = old('event_form') === $formKey && $errors->any();
    $value = fn (string $name, mixed $default = '') => $formHasErrors ? old($name, $default) : $default;
    $utcKickoff = $editing ? $editingEvent->kickoff_at->copy()->utc() : null;
@endphp

<dialog id="{{ $dialogId }}" @if ($formHasErrors) data-auto-open @endif class="event-modal m-auto max-h-[92vh] w-[min(94vw,700px)] max-w-none overflow-y-auto rounded-2xl border border-[#3b304d] bg-[#100c1a] p-0 text-white shadow-[0_28px_90px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/80" aria-labelledby="{{ $dialogId }}-heading">
    <div class="event-modal-header relative flex items-center justify-between gap-4 overflow-hidden border-b border-white/10 px-6 py-5">
        <div class="relative z-10 flex items-center gap-4">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-[#d5ff62]/20 bg-[#d5ff62]/10 text-[#c8ff45] shadow-[0_0_20px_rgba(213,255,98,0.1)]" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" class="h-6 w-6"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18"/></svg></span>
            <span>
                <h2 id="{{ $dialogId }}-heading" class="text-[22px] font-bold leading-tight text-white">{{ $editing ? 'Uredi event' : 'Novi event' }}</h2>
                <p class="mt-0.5 text-xs text-[#aaa2bb]">Datum i vreme su u UTC vremenskoj zoni.</p>
            </span>
        </div>
        <button type="button" data-close-modal aria-label="Zatvori" class="relative z-10 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-white/10 bg-white/10 text-xl leading-none text-white hover:bg-white/20">×</button>
    </div>

    <form method="POST" action="{{ $editing ? route('operator.events.update', $editingEvent) : route('operator.events.store') }}" data-event-form data-mode="{{ $editing ? 'edit' : 'create' }}" data-search-url="{{ route('operator.sports.search') }}" class="event-modal-form space-y-3 px-4 py-4 sm:px-6">
        @csrf
        @if ($editing) @method('PATCH') @endif
        <input type="hidden" name="event_form" value="{{ $formKey }}">
        <div>
            <label for="event-sport-{{ $suffix }}" class="mb-1.5 block text-xs font-semibold text-slate-700">Sport</label>
            <select id="event-sport-{{ $suffix }}" name="sport" data-event-sport @disabled($editing) class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-[#315fae] focus:outline-none focus:ring-2 focus:ring-[#315fae]/15">
                @foreach (\App\Sport::cases() as $sport)
                    <option value="{{ $sport->value }}" @selected($value('sport', $editingEvent?->sport->value ?? \App\Sport::Football->value) === $sport->value)>{{ $sport->label() }}</option>
                @endforeach
            </select>
            @if ($editing) <input type="hidden" name="sport" value="{{ $editingEvent->sport->value }}"> @endif
            @if ($formHasErrors) @error('sport') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
        </div>
        <div class="event-modal-panel grid gap-4 rounded-xl border border-white/10 p-3 sm:grid-cols-2">
            <div>
                <label for="event-date-{{ $suffix }}" class="mb-1.5 block text-xs font-semibold text-slate-700">Datum</label>
                <input id="event-date-{{ $suffix }}" data-event-date type="date" name="event_date" required value="{{ $value('event_date', $utcKickoff?->format('Y-m-d') ?? '') }}" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-[#315fae] focus:outline-none focus:ring-2 focus:ring-[#315fae]/15">
                @if ($formHasErrors) @error('event_date') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
            </div>
            <div>
                <label for="event-time-{{ $suffix }}" class="mb-1.5 block text-xs font-semibold text-slate-700">Vreme</label>
                <input id="event-time-{{ $suffix }}" data-event-time type="time" name="event_time" required value="{{ $value('event_time', $utcKickoff?->format('H:i') ?? '') }}" @disabled(! $value('event_date', $utcKickoff?->format('Y-m-d') ?? '')) class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-[#315fae] focus:outline-none focus:ring-2 focus:ring-[#315fae]/15 disabled:bg-slate-100 disabled:text-slate-400">
                @if ($formHasErrors) @error('event_time') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
            </div>
        </div>

        <div data-sports-field data-type="competition" data-original-name="{{ $editingEvent?->competition ?? '' }}" class="relative">
            <label for="event-competition-{{ $suffix }}" class="mb-1.5 block text-xs font-semibold text-slate-700">Liga</label>
            <input id="event-competition-{{ $suffix }}" data-sports-input type="text" name="competition_name" value="{{ $value('competition_name', $editingEvent?->competition ?? '') }}" placeholder="Kucajte naziv lige..." autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="event-competition-{{ $suffix }}-results" @disabled(! $value('event_time', $utcKickoff?->format('H:i') ?? '')) class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm focus:border-[#315fae] focus:outline-none focus:ring-2 focus:ring-[#315fae]/15 disabled:bg-slate-100 disabled:text-slate-400">
            <input data-sports-id type="hidden" name="competition_api_id" value="{{ $value('competition_api_id', $editingEvent?->competition_api_id ?? '') }}">
            <div id="event-competition-{{ $suffix }}-results" data-sports-results role="listbox" hidden class="absolute z-20 mt-1 max-h-48 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white p-1 shadow-lg"></div>
            @if ($formHasErrors) @error('competition_api_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
            @if ($formHasErrors) @error('competition_name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div data-sports-field data-type="club" data-original-name="{{ $editingEvent?->home_team ?? '' }}" class="relative">
                <label for="event-home-team-{{ $suffix }}" class="mb-1.5 block text-xs font-semibold text-slate-700">Domaćin</label>
                <input id="event-home-team-{{ $suffix }}" data-sports-input type="text" name="home_team_name" value="{{ $value('home_team_name', $editingEvent?->home_team ?? '') }}" placeholder="Kucajte naziv tima..." autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="event-home-{{ $suffix }}-results" @disabled(! $value('competition_name', $editingEvent?->competition ?? '')) class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm focus:border-[#315fae] focus:outline-none focus:ring-2 focus:ring-[#315fae]/15 disabled:bg-slate-100 disabled:text-slate-400">
                <input data-sports-id type="hidden" name="home_club_api_id" value="{{ $value('home_club_api_id', $editingEvent?->home_club_api_id ?? '') }}">
                <div id="event-home-{{ $suffix }}-results" data-sports-results role="listbox" hidden class="absolute z-20 mt-1 max-h-48 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white p-1 shadow-lg"></div>
                @if ($formHasErrors) @error('home_club_api_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
            @if ($formHasErrors) @error('home_team_name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
            </div>
            <div data-sports-field data-type="club" data-original-name="{{ $editingEvent?->away_team ?? '' }}" class="relative">
                <label for="event-away-team-{{ $suffix }}" class="mb-1.5 block text-xs font-semibold text-slate-700">Gost</label>
                <input id="event-away-team-{{ $suffix }}" data-sports-input type="text" name="away_team_name" value="{{ $value('away_team_name', $editingEvent?->away_team ?? '') }}" placeholder="Kucajte naziv tima..." autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="event-away-{{ $suffix }}-results" @disabled(! $value('competition_name', $editingEvent?->competition ?? '')) class="w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm focus:border-[#315fae] focus:outline-none focus:ring-2 focus:ring-[#315fae]/15 disabled:bg-slate-100 disabled:text-slate-400">
                <input data-sports-id type="hidden" name="away_club_api_id" value="{{ $value('away_club_api_id', $editingEvent?->away_club_api_id ?? '') }}">
                <div id="event-away-{{ $suffix }}-results" data-sports-results role="listbox" hidden class="absolute z-20 mt-1 max-h-48 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white p-1 shadow-lg"></div>
                @if ($formHasErrors) @error('away_club_api_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
            @if ($formHasErrors) @error('away_team_name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
            </div>
        </div>

        <div class="event-modal-panel rounded-xl border border-white/10 p-3">
            <label for="event-srt-stream-{{ $suffix }}" class="mb-1.5 block text-xs font-semibold text-slate-700">SRT stream za prenos i Streamcut</label>
            <select id="event-srt-stream-{{ $suffix }}" name="streamcut_stream_id" data-srt-select class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-[#315fae] focus:outline-none focus:ring-2 focus:ring-[#315fae]/15">
                <option value="">Bez SRT streama</option>
                @foreach ($eventStreams as $stream)
                    @if ($stream->protocol === 'srt')
                        <option value="{{ $stream->id }}" data-srt-path="{{ $stream->srtPath() }}" @selected((string) $value('streamcut_stream_id', $editingEvent?->streamcut_stream_id ?? '') === (string) $stream->id)>{{ $stream->name }}</option>
                    @endif
                @endforeach
            </select>
            @if ($formHasErrors) @error('streamcut_stream_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
            <p class="mt-1.5 text-xs text-slate-500">Jedan SRT izvor je dovoljan. Lokalna konverzija pravi HLS za pregled u pregledaču.</p>
        </div>

        <div class="event-modal-panel rounded-xl border border-white/10 p-3">
            <label for="event-stream-{{ $suffix }}" class="mb-1.5 block text-xs font-semibold text-slate-700">Poseban HLS stream (opciono)</label>
            <select id="event-stream-{{ $suffix }}" name="stream_id" class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm focus:border-[#315fae] focus:outline-none focus:ring-2 focus:ring-[#315fae]/15">
                <option value="">{{ $editing ? 'Zadrži postojeći HLS stream' : 'Bez HLS streama' }}</option>
                @foreach ($eventStreams as $stream)
                    @if ($stream->protocol === 'hls')
                        <option value="{{ $stream->id }}" @selected((string) $value('stream_id') === (string) $stream->id)>{{ $stream->name }}</option>
                    @endif
                @endforeach
            </select>
            @if ($editing) <p class="mt-1.5 text-xs text-slate-500">Trenutno: {{ $editingEvent->stream?->name ?? ($editingEvent->stream_url ? 'Povezan HLS izvor' : 'Nije povezan') }}</p> @endif
            @if ($formHasErrors) @error('stream_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
            <p class="mt-1.5 text-xs text-slate-500">Ostavite prazno kada koristite SRT; ovo služi samo ako već imate nezavisan HLS izvor.</p>
            @if (($receivedHls ?? collect())->isNotEmpty())
                <label for="event-mimir-{{ $suffix }}" class="mt-4 mb-1.5 block text-xs font-semibold text-[#d9d0e5]">Mimir TS prenos</label>
                <select id="event-mimir-{{ $suffix }}" name="mimir_id" class="w-full rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2.5 text-sm text-white focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/20">
                    <option value="">{{ $editing ? 'Zadrži postojeći izvor' : 'Bez Mimir prenosa' }}</option>
                    @foreach ($receivedHls as $recording)
                        <option value="{{ $recording->mimir_id }}" @selected((string) $value('mimir_id', $editingEvent?->stream_url === $recording->playlist_url ? $recording->mimir_id : '') === (string) $recording->mimir_id)>Mimir {{ $recording->mimir_id }}</option>
                    @endforeach
                </select>
                <p class="mt-1.5 text-xs text-[#aaa2bb]">Izbor Mimir prenosa povezuje njegovu rastuću HLS listu sa eventom.</p>
                @if ($formHasErrors) @error('mimir_id') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
            @endif
            @if (auth()->user()->role === 'admin')
                <label for="event-direct-hls-{{ $suffix }}" class="mt-4 mb-1.5 block text-xs font-semibold text-[#d9d0e5]">Direktan HLS URL (opciono)</label>
                <input id="event-direct-hls-{{ $suffix }}" name="stream_url" type="url" maxlength="2048" value="{{ $value('stream_url', $editingEvent?->stream_url ?? '') }}" placeholder="https://.../index.m3u8" class="w-full rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2.5 text-sm text-white placeholder:text-[#9d92ad] focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/20">
                <p class="mt-1.5 text-xs text-[#aaa2bb]">Unesite URL kada prenos nije na listi HLS streamova. Može da se koristi uz SRT izvor za Streamcut.</p>
                @if ($formHasErrors) @error('stream_url') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
            @endif
        </div>

        <div class="event-modal-panel rounded-xl border border-white/10 p-3">
            <p class="mb-3 text-sm font-bold text-white">MP4 snimci poluvremena</p>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (['first_half_mp4_url' => 'Prvo poluvreme', 'second_half_mp4_url' => 'Drugo poluvreme'] as $field => $label)
                    <div data-mp4-combobox class="relative min-w-0">
                        <label for="event-{{ $field }}-{{ $suffix }}" class="mb-1.5 block text-xs font-semibold text-[#d9d0e5]">{{ $label }}</label>
                        <input id="event-{{ $field }}-{{ $suffix }}" data-mp4-input name="{{ $field }}" type="url" maxlength="2048" value="{{ $value($field, $editingEvent?->{$field} ?? '') }}" placeholder="https://.../snimak.mp4" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="event-{{ $field }}-{{ $suffix }}-options" class="w-full min-w-0 rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2.5 text-sm text-white placeholder:text-[#9d92ad] focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/20">
                        <div id="event-{{ $field }}-{{ $suffix }}-options" data-mp4-results role="listbox" hidden class="absolute left-0 right-0 top-full z-40 mt-1 max-h-52 overflow-y-auto rounded-xl border border-[#5a466e] bg-[#21182f] p-1.5 shadow-[0_16px_36px_rgba(0,0,0,0.55)]">
                            @foreach ($receivedMp4s ?? [] as $recording)
                                <button data-mp4-option data-url="{{ $recording->url }}" type="button" role="option" aria-selected="false" class="block w-full rounded-lg px-3 py-2 text-left text-xs text-[#f5f1fa] hover:bg-[#42305c] focus:bg-[#42305c] focus:outline-none aria-selected:bg-[#c8ff45] aria-selected:text-[#171321]"><span class="block font-semibold">Mimir {{ $recording->mimir_id }}</span><span class="block truncate opacity-75">{{ $recording->url }}</span></button>
                            @endforeach
                        </div>
                        @if ($formHasErrors) @error($field) <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
                    </div>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-[#aaa2bb]">Unesite MP4 URL koji je kolega poslao ili izaberite već primljen Mimir snimak. Svako poluvreme može imati svoj fajl.</p>
        </div>

        <div class="event-modal-panel grid gap-4 rounded-xl border border-white/10 p-3 sm:grid-cols-2">
            <div>
                <label for="event-source-path-{{ $suffix }}" class="mb-1.5 block text-xs font-semibold text-slate-700">SRT putanja za Streamcut</label>
                <input id="event-source-path-{{ $suffix }}" data-srt-path-input name="streamcut_source_path" type="text" maxlength="255" value="{{ $value('streamcut_source_path', $editingEvent?->streamcut_source_path ?? '') }}" placeholder="npr. ips-liv-2" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 font-mono text-sm focus:border-[#315fae] focus:outline-none focus:ring-2 focus:ring-[#315fae]/15">
                @if ($formHasErrors) @error('streamcut_source_path') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
            </div>
            <div>
                <label for="event-sport-id-{{ $suffix }}" class="mb-1.5 block text-xs font-semibold text-slate-700">Sportradar ID (opciono)</label>
                <input id="event-sport-id-{{ $suffix }}" name="streamcut_sport_event_id" type="text" maxlength="255" value="{{ $value('streamcut_sport_event_id', $editingEvent?->streamcut_sport_event_id ?? '') }}" placeholder="sr:sport_event:72221244" class="w-full rounded-lg border border-slate-200 px-3 py-2.5 font-mono text-sm focus:border-[#315fae] focus:outline-none focus:ring-2 focus:ring-[#315fae]/15">
                @if ($formHasErrors) @error('streamcut_sport_event_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror @endif
            </div>
        </div>
        <p class="text-xs text-slate-500">SRT izvor može da se prati i ručno seče bez Sportradar ID-ja. ID unesite kada ga dobijete.</p>
        @if (auth()->user()->role === 'admin')
            <div class="event-modal-panel rounded-xl border border-white/10 p-3">
                <p class="mb-3 text-sm font-bold text-white">Materijal za fini rez</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="text-xs font-semibold text-[#d9d0e5]">Pre klipa (s)
                        <input name="fine_cut_before_seconds" type="number" min="0" max="120" value="{{ $value('fine_cut_before_seconds', $editingEvent?->fineCutBeforeSeconds() ?? config('streamcut.context_before_seconds', 20)) }}" class="mt-1.5 block w-full rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2.5 text-sm text-white focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/20">
                        @if ($formHasErrors) @error('fine_cut_before_seconds') <span class="mt-1 block text-xs text-rose-300">{{ $message }}</span> @enderror @endif
                    </label>
                    <label class="text-xs font-semibold text-[#d9d0e5]">Posle klipa (s)
                        <input name="fine_cut_after_seconds" type="number" min="0" max="120" value="{{ $value('fine_cut_after_seconds', $editingEvent?->fineCutAfterSeconds() ?? config('streamcut.context_after_seconds', 20)) }}" class="mt-1.5 block w-full rounded-lg border border-[#544363] bg-[#251c34] px-3 py-2.5 text-sm text-white focus:border-[#c8ff45] focus:outline-none focus:ring-2 focus:ring-[#c8ff45]/20">
                        @if ($formHasErrors) @error('fine_cut_after_seconds') <span class="mt-1 block text-xs text-rose-300">{{ $message }}</span> @enderror @endif
                    </label>
                </div>
                @if ($editing)
                    <div class="mt-4 border-t border-white/10 pt-3 text-xs text-[#aaa2bb]">
                        <p class="font-semibold text-[#d9d0e5]">Streamcut Callback URL</p>
                        <code class="mt-1 block break-all rounded-lg bg-[#21182f] px-3 py-2 text-[#e6deef]">{{ route('api.events.streamcut', $editingEvent) }}</code>
                        <p class="mt-2">Spremno: {{ $editingEvent->streamcut_ready_count ?? 0 }} · Čeka video: {{ $editingEvent->streamcut_missing_count ?? 0 }}</p>
                    </div>
                @endif
            </div>
        @endif
        @if ($editing && $editingEvent->streamcut_started_at)
            <p class="text-xs font-semibold text-emerald-700">Streamcut pokrenut · posao {{ $editingEvent->streamcut_start_job_id }}</p>
        @elseif ($editing && $editingEvent->streamcut_start_error)
            <p class="text-xs font-semibold text-rose-700">Streamcut: {{ $editingEvent->streamcut_start_error }} Ponovni pokušaj je automatski.</p>
        @endif

        <div class="event-modal-footer relative -mx-4 flex justify-end overflow-hidden border-t border-white/10 px-4 pt-5 pb-1 sm:-mx-6 sm:px-6">
            <button type="submit" class="relative z-10 inline-flex min-w-44 items-center justify-center gap-2 rounded-xl bg-[#c8ff45] px-5 py-3 text-sm font-bold text-[#171321] shadow-[0_0_18px_rgba(200,255,69,0.2)] transition hover:bg-[#dbff80] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45] focus-visible:ring-offset-2 focus-visible:ring-offset-[#100c1a]"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5" aria-hidden="true"><path d="M12 3v12m0 0-4-4m4 4 4-4M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/></svg>{{ $editing ? 'Sačuvaj izmene' : 'Sačuvaj event' }}</button>
        </div>
    </form>
</dialog>
