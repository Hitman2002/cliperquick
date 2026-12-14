<!doctype html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Događaji · Admin · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('cliperquick-favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f5f7fb] font-sans text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-6 py-5">
            <span class="text-lg font-bold text-[#102447]">CliperQuick<span class="text-[#315fae]">.</span> <span class="ml-3 text-xs font-semibold uppercase tracking-[0.15em] text-slate-400">Admin</span></span>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="text-sm font-semibold text-slate-600 hover:text-[#315fae]">Odjavi se</button></form>
        </div>
    </header>
    <main class="mx-auto max-w-6xl px-6 py-10">
        <div class="mb-8">
            <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#6b84b3]">Administracija</p>
            <h1 class="mt-2 text-3xl font-bold text-[#102447]">Događaji i video izvori</h1>
            <p class="mt-2 text-sm text-slate-500">HLS URL za svaki događaj podešava se ovde.</p>
            <a href="{{ route('admin.live-monitoring.index') }}" class="mt-4 inline-flex rounded-lg bg-[#102447] px-4 py-2 text-sm font-semibold text-white hover:bg-[#203a65]">Dodela LiveMonitoring eventa →</a>
        </div>

        @if (session('status'))<div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $errors->first() }}</div>@endif

        <div class="space-y-4">
            @forelse ($events as $event)
                <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="event-{{ $event->id }}-heading">
                    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-[#6b84b3]">{{ $event->competition }}</p>
                            <h2 id="event-{{ $event->id }}-heading" class="mt-1 text-lg font-bold text-[#102447]">{{ $event->home_team }} — {{ $event->away_team }}</h2>
                            <p class="mt-1 text-xs text-slate-500">{{ $event->kickoff_at->copy()->utc()->format('d.m.Y. H:i') }} UTC</p>
                        </div>
                        <span class="rounded-md bg-[#e8efff] px-2.5 py-1 text-xs font-semibold text-[#315fae]">{{ $event->status->label() }}</span>
                    </div>
                    <form method="POST" action="{{ route('admin.events.stream.update', $event) }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        @csrf @method('PATCH')
                        <input type="hidden" name="event_id" value="{{ $event->id }}">
                        <label for="event-{{ $event->id }}-stream" class="min-w-0 flex-1 text-xs font-semibold text-slate-600">HLS URL
                            <input id="event-{{ $event->id }}-stream" type="url" name="stream_url" value="{{ (string) old('event_id') === (string) $event->id ? old('stream_url', $event->stream_url) : $event->stream_url }}" placeholder="https://.../index.m3u8" class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800 outline-none focus:border-[#315fae]">
                        </label>
                        <button type="submit" class="rounded-md bg-[#315fae] px-5 py-2.5 text-sm font-bold text-white hover:bg-[#244d93]">Sačuvaj izvor</button>
                    </form>
                    <div class="mt-4 grid gap-3 border-t border-slate-100 pt-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                        <form method="POST" action="{{ route('admin.events.streamcut.update', $event) }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                            @csrf @method('PATCH')
                            <label for="event-{{ $event->id }}-streamcut" class="min-w-0 flex-1 text-xs font-semibold text-slate-600">Streamcut sportEventId
                                <input id="event-{{ $event->id }}-streamcut" name="streamcut_sport_event_id" value="{{ $event->streamcut_sport_event_id }}" placeholder="sr:sport_event:..." class="mt-1 block w-full rounded-md border border-slate-200 bg-white px-3 py-2.5 text-sm font-normal text-slate-800 outline-none focus:border-[#315fae]">
                            </label>
                            <button type="submit" class="rounded-md border border-[#315fae] px-4 py-2.5 text-sm font-bold text-[#315fae] hover:bg-[#e8efff]">Sačuvaj ID</button>
                        </form>
                        <div class="min-w-0 text-xs text-slate-600">
                            <p class="font-semibold">Callback URL</p>
                            <code class="mt-1 block break-all rounded-md bg-slate-100 px-3 py-2.5 text-slate-800">{{ route('api.events.streamcut', $event) }}</code>
                            <p class="mt-2">Spremno: <strong>{{ $event->streamcut_ready_count }}</strong> · Čeka video: <strong>{{ $event->streamcut_missing_count }}</strong></p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('admin.events.fine-cut.update', $event) }}" class="mt-4 flex flex-wrap items-end gap-3 border-t border-slate-100 pt-4">
                        @csrf @method('PATCH')
                        <div class="min-w-48 flex-1">
                            <p class="text-xs font-bold text-[#102447]">Materijal za fini rez</p>
                            <p class="mt-1 text-xs text-slate-500">Dodatni snimak oko finalnog Streamcut klipa.</p>
                        </div>
                        <label class="text-xs font-semibold text-slate-600">Pre klipa (s)
                            <input type="number" name="fine_cut_before_seconds" min="0" max="120" value="{{ $event->fineCutBeforeSeconds() }}" class="mt-1 block w-24 rounded-md border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-800">
                        </label>
                        <label class="text-xs font-semibold text-slate-600">Posle klipa (s)
                            <input type="number" name="fine_cut_after_seconds" min="0" max="120" value="{{ $event->fineCutAfterSeconds() }}" class="mt-1 block w-24 rounded-md border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-800">
                        </label>
                        <button type="submit" class="rounded-md bg-[#102447] px-4 py-2.5 text-sm font-bold text-white hover:bg-[#203a65]">Sačuvaj</button>
                    </form>
                </section>
            @empty
                <div class="rounded-lg border border-slate-200 bg-white px-6 py-12 text-center text-sm text-slate-500">Nema događaja za podešavanje.</div>
            @endforelse
        </div>
        <div class="mt-6">{{ $events->links() }}</div>
    </main>
</body>
</html>
