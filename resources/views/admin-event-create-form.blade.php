@php
    $formHasErrors = old('event_form') === 'create' && $errors->any();
    $value = fn (string $name, mixed $default = '') => $formHasErrors ? old($name, $default) : $default;
    $inputClass = 'w-full min-w-0 rounded-lg border border-[#5b486e] bg-[#241b32] px-3 py-2 text-sm text-white placeholder:text-[#9f92ae] focus:border-[#b46af5] focus:outline-none focus:ring-2 focus:ring-[#b46af5]/15 disabled:cursor-not-allowed disabled:opacity-55';
    $labelClass = 'mb-1.5 block text-xs font-semibold text-[#e8e0f0]';
@endphp

<form method="POST" action="{{ route('operator.events.store') }}" data-event-form data-mode="create" data-search-url="{{ route('operator.sports.search') }}" class="space-y-3">
    @csrf
    <input type="hidden" name="event_form" value="create">

    <section class="rounded-2xl border border-[#6b319c] bg-[#160e26]/95 p-4 shadow-[0_12px_32px_rgba(0,0,0,0.2)] sm:p-5" aria-labelledby="create-event-basic-heading">
        <h2 id="create-event-basic-heading" class="mb-4 flex items-center gap-2.5 text-sm font-bold text-white">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5 text-[#d7b1ff]" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m12 4 3 3-1 4h-4L9 7l3-3Zm-6 6 3 2v4l-3 2m12-8-3 2v4l3 2m-9 2 3-2 3 2"/></svg>
            Osnovne informacije
        </h2>
        <div class="grid gap-x-4 gap-y-3 sm:grid-cols-2">
            <div>
                <label for="create-event-sport" class="{{ $labelClass }}">Sport <span class="text-[#e795fb]">*</span></label>
                <select id="create-event-sport" name="sport" data-event-sport class="{{ $inputClass }}">
                    @foreach (\App\Sport::cases() as $sport)
                        <option value="{{ $sport->value }}" @selected($value('sport', \App\Sport::Football->value) === $sport->value)>{{ $sport->label() }}</option>
                    @endforeach
                </select>
                @if ($formHasErrors) @error('sport') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
            </div>
            <div data-sports-field data-type="competition" data-original-name="" class="relative">
                <label for="create-event-competition" class="{{ $labelClass }}">Liga</label>
                <input id="create-event-competition" data-sports-input name="competition_name" type="text" value="{{ $value('competition_name') }}" placeholder="Kucajte naziv lige..." autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="create-event-competition-results" @disabled(! $value('event_time')) class="{{ $inputClass }}">
                <input data-sports-id name="competition_api_id" type="hidden" value="{{ $value('competition_api_id') }}">
                <div id="create-event-competition-results" data-sports-results role="listbox" hidden class="absolute z-30 mt-1 max-h-48 w-full overflow-y-auto rounded-lg border border-[#6b319c] bg-white p-1 shadow-xl"></div>
                @if ($formHasErrors) @error('competition_api_id') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @error('competition_name') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="create-event-date" class="{{ $labelClass }}">Datum <span class="text-[#e795fb]">*</span></label>
                    <input id="create-event-date" data-event-date name="event_date" type="date" required value="{{ $value('event_date') }}" class="{{ $inputClass }} [color-scheme:dark]">
                    @if ($formHasErrors) @error('event_date') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
                </div>
                <div>
                    <label for="create-event-time" class="{{ $labelClass }}">Vreme <span class="text-[#e795fb]">*</span></label>
                    <input id="create-event-time" data-event-time name="event_time" type="time" required value="{{ $value('event_time') }}" @disabled(! $value('event_date')) class="{{ $inputClass }} [color-scheme:dark]">
                    @if ($formHasErrors) @error('event_time') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
                </div>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (['home' => ['Domaćin', 'home_team_name', 'home_club_api_id'], 'away' => ['Gost', 'away_team_name', 'away_club_api_id']] as $side => [$label, $name, $apiId])
                    <div data-sports-field data-type="club" data-original-name="" class="relative">
                        <label for="create-event-{{ $side }}" class="{{ $labelClass }}">{{ $label }}</label>
                        <input id="create-event-{{ $side }}" data-sports-input name="{{ $name }}" type="text" value="{{ $value($name) }}" placeholder="Kucajte naziv tima..." autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="create-event-{{ $side }}-results" @disabled(! $value('competition_name')) class="{{ $inputClass }}">
                        <input data-sports-id name="{{ $apiId }}" type="hidden" value="{{ $value($apiId) }}">
                        <div id="create-event-{{ $side }}-results" data-sports-results role="listbox" hidden class="absolute z-30 mt-1 max-h-48 w-full overflow-y-auto rounded-lg border border-[#6b319c] bg-white p-1 shadow-xl"></div>
                        @if ($formHasErrors) @error($apiId) <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @error($name) <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="rounded-2xl border border-[#6b319c] bg-[#160e26]/95 p-4 shadow-[0_12px_32px_rgba(0,0,0,0.2)] sm:p-5" aria-labelledby="create-event-sources-heading">
        <h2 id="create-event-sources-heading" class="mb-4 flex items-center gap-2.5 text-sm font-bold text-white">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5 text-[#c06cff]" aria-hidden="true"><path d="M9 9a4 4 0 0 0 0 6m6-6a4 4 0 0 1 0 6M6 6a8 8 0 0 0 0 12m12-12a8 8 0 0 1 0 12"/><circle cx="12" cy="12" r="1" fill="currentColor"/></svg>
            Video izvori
        </h2>
        <div class="grid gap-3 sm:grid-cols-2">
            <div>
                <label for="create-event-srt" class="{{ $labelClass }}">SRT stream za prenos</label>
                <select id="create-event-srt" name="streamcut_stream_id" data-srt-select class="{{ $inputClass }}">
                    <option value="">Bez SRT streama</option>
                    @foreach ($eventStreams as $stream)
                        @if ($stream->protocol === 'srt')
                            <option value="{{ $stream->id }}" data-srt-path="{{ $stream->srtPath() }}" @selected((string) $value('streamcut_stream_id') === (string) $stream->id)>{{ $stream->name }}</option>
                        @endif
                    @endforeach
                </select>
                @if ($formHasErrors) @error('streamcut_stream_id') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
            </div>
            <div>
                <label for="create-event-hls" class="{{ $labelClass }}">Poseban HLS stream (opciono)</label>
                <select id="create-event-hls" name="stream_id" class="{{ $inputClass }}">
                    <option value="">Bez HLS streama</option>
                    @foreach ($eventStreams as $stream)
                        @if ($stream->protocol === 'hls')
                            <option value="{{ $stream->id }}" @selected((string) $value('stream_id') === (string) $stream->id)>{{ $stream->name }}</option>
                        @endif
                    @endforeach
                </select>
                @if ($formHasErrors) @error('stream_id') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
            </div>
            <div class="sm:col-span-2">
                <label for="create-event-direct-hls" class="{{ $labelClass }}">Direktan HLS URL (opciono)</label>
                <input id="create-event-direct-hls" name="stream_url" type="url" maxlength="2048" value="{{ $value('stream_url') }}" placeholder="https://..." class="{{ $inputClass }}">
                @if ($formHasErrors) @error('stream_url') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
            </div>
            @if (($receivedHls ?? collect())->isNotEmpty())
                <div class="sm:col-span-2">
                    <label for="create-event-mimir" class="{{ $labelClass }}">Mimir TS prenos (opciono)</label>
                    <select id="create-event-mimir" name="mimir_id" class="{{ $inputClass }}">
                        <option value="">Bez Mimir prenosa</option>
                        @foreach ($receivedHls as $recording)
                            <option value="{{ $recording->mimir_id }}" @selected((string) $value('mimir_id') === (string) $recording->mimir_id)>Mimir {{ $recording->mimir_id }}</option>
                        @endforeach
                    </select>
                    @if ($formHasErrors) @error('mimir_id') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
                </div>
            @endif
        </div>
    </section>

    <section class="rounded-2xl border border-[#6b319c] bg-[#160e26]/95 p-4 shadow-[0_12px_32px_rgba(0,0,0,0.2)] sm:p-5" aria-labelledby="create-event-mp4-heading">
        <h2 id="create-event-mp4-heading" class="mb-4 flex items-center gap-2.5 text-sm font-bold text-white">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5 text-[#c06cff]" aria-hidden="true"><rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 10h18M8 5l3 5m3-5 3 5"/></svg>
            MP4 snimci poluvremena
        </h2>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (['first_half_mp4_url' => 'Prvo poluvreme', 'second_half_mp4_url' => 'Drugo poluvreme'] as $field => $label)
                <div data-mp4-combobox class="relative min-w-0">
                    <label for="create-event-{{ $field }}" class="{{ $labelClass }}">{{ $label }}</label>
                    <input id="create-event-{{ $field }}" data-mp4-input name="{{ $field }}" type="url" maxlength="2048" value="{{ $value($field) }}" placeholder="https://.../snimak.mp4" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="create-event-{{ $field }}-options" class="{{ $inputClass }}">
                    <div id="create-event-{{ $field }}-options" data-mp4-results role="listbox" hidden class="absolute left-0 right-0 top-full z-40 mt-1 max-h-52 overflow-y-auto rounded-xl border border-[#6b319c] bg-[#21182f] p-1.5 shadow-xl">
                        @foreach ($receivedMp4s ?? [] as $recording)
                            <button data-mp4-option data-url="{{ $recording->url }}" type="button" role="option" aria-selected="false" class="block w-full rounded-lg px-3 py-2 text-left text-xs text-white hover:bg-[#42305c] focus:bg-[#42305c] focus:outline-none"><span class="block font-semibold">Mimir {{ $recording->mimir_id }}</span><span class="block truncate opacity-75">{{ $recording->url }}</span></button>
                        @endforeach
                    </div>
                    @if ($formHasErrors) @error($field) <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
                </div>
            @endforeach
        </div>
    </section>

    <div class="grid gap-3 md:grid-cols-5">
        <section class="rounded-2xl border border-[#6b319c] bg-[#160e26]/95 p-4 shadow-[0_12px_32px_rgba(0,0,0,0.2)] sm:p-5 md:col-span-3" aria-labelledby="create-event-streamcut-heading">
            <h2 id="create-event-streamcut-heading" class="mb-4 flex items-center gap-2.5 text-sm font-bold text-white">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5 text-[#c06cff]" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="19" cy="5" r="2"/><circle cx="19" cy="19" r="2"/><path d="m7 11 10-5M7 13l10 5"/></svg>
                SRT putanja i Sportradar
            </h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="create-event-source-path" class="{{ $labelClass }}">SRT putanja za Streamcut</label>
                    <input id="create-event-source-path" data-srt-path-input name="streamcut_source_path" type="text" maxlength="255" value="{{ $value('streamcut_source_path') }}" placeholder="npr. ips-liv-2" class="{{ $inputClass }}">
                    @if ($formHasErrors) @error('streamcut_source_path') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
                </div>
                <div>
                    <label for="create-event-sport-id" class="{{ $labelClass }}">Sportradar ID (opciono)</label>
                    <input id="create-event-sport-id" name="streamcut_sport_event_id" type="text" maxlength="255" value="{{ $value('streamcut_sport_event_id') }}" placeholder="sr:sport_event:72221244" class="{{ $inputClass }}">
                    @if ($formHasErrors) @error('streamcut_sport_event_id') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
                </div>
            </div>
        </section>
        <section class="rounded-2xl border border-[#6b319c] bg-[#160e26]/95 p-4 shadow-[0_12px_32px_rgba(0,0,0,0.2)] sm:p-5 md:col-span-2" aria-labelledby="create-event-fine-cut-heading">
            <h2 id="create-event-fine-cut-heading" class="mb-4 flex items-center gap-2.5 text-sm font-bold text-white">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5 text-[#c06cff]" aria-hidden="true"><circle cx="6" cy="6" r="2"/><circle cx="6" cy="18" r="2"/><path d="m8 7 11 11M8 17 19 6"/></svg>
                Materijal za fini rez
            </h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="create-event-before" class="{{ $labelClass }}">Pre klipa (s)</label>
                    <input id="create-event-before" name="fine_cut_before_seconds" type="number" min="0" max="120" value="{{ $value('fine_cut_before_seconds', config('streamcut.context_before_seconds', 20)) }}" class="{{ $inputClass }} [color-scheme:dark]">
                    @if ($formHasErrors) @error('fine_cut_before_seconds') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
                </div>
                <div>
                    <label for="create-event-after" class="{{ $labelClass }}">Posle klipa (s)</label>
                    <input id="create-event-after" name="fine_cut_after_seconds" type="number" min="0" max="120" value="{{ $value('fine_cut_after_seconds', config('streamcut.context_after_seconds', 20)) }}" class="{{ $inputClass }} [color-scheme:dark]">
                    @if ($formHasErrors) @error('fine_cut_after_seconds') <p class="mt-1 text-xs text-rose-300">{{ $message }}</p> @enderror @endif
                </div>
            </div>
        </section>
    </div>

    <div class="flex items-center justify-between gap-3 rounded-2xl border border-[#49345f] bg-[#120c1f]/95 px-4 py-3 sm:px-5">
        <a href="{{ route('operator.workspace', ['section' => 'events']) }}" class="inline-flex items-center gap-2 rounded-lg border border-[#5b486e] px-4 py-2 text-xs font-semibold text-white transition hover:border-[#b46af5] hover:bg-white/5"><span aria-hidden="true">×</span> Otkaži</a>
        <button type="submit" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-[#d5ff62] px-5 py-2 text-xs font-bold text-[#171321] shadow-[0_0_18px_rgba(213,255,98,0.16)] transition hover:bg-[#e2ff91] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#d5ff62]"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-4" aria-hidden="true"><path d="M12 3v12m0 0-4-4m4 4 4-4M4 16v3a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-3"/></svg> Sačuvaj event</button>
    </div>
</form>
