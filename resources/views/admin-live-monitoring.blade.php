<!doctype html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>LiveMonitoring dodele · Admin · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('cliperquick-favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f5f7fb] font-sans text-slate-900 antialiased">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-6 py-5">
            <a href="{{ route('admin') }}" class="text-lg font-bold text-[#102447]">CliperQuick<span class="text-[#315fae]">.</span> <span class="ml-3 text-xs font-semibold uppercase tracking-[0.15em] text-slate-400">Admin</span></a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="text-sm font-semibold text-slate-600 hover:text-[#315fae]">Odjavi se</button></form>
        </div>
    </header>

    <main data-admin-live-monitoring class="mx-auto max-w-7xl px-6 py-9">
        <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.16em] text-[#6b84b3]">Administracija / LiveMonitoring</p>
                <h1 class="mt-2 text-3xl font-bold text-[#102447]">Dodela eventa za četiri streama</h1>
                <p class="mt-2 text-sm text-slate-500">Zadržite klik na prvom eventu, zatim izaberite još tri. Izaberite Live Manager nalog u prozoru koji se otvori.</p>
            </div>
            <a href="{{ route('admin') }}" class="rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-[#315fae] hover:bg-[#e8efff]">← Podešavanja eventa</a>
        </div>

        @if (session('status'))<div role="status" class="mb-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="mb-5 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">Dodela nije sačuvana: {{ $errors->first() }}</div>@endif

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <section aria-labelledby="event-list-heading" class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="event-list-heading" class="text-lg font-bold text-[#102447]">Svi eventi <span class="text-sm font-medium text-slate-400">({{ $events->count() }})</span></h2>
                        <p data-selection-count class="mt-1 text-xs text-slate-500" role="status">Izabrano 0 od 4</p>
                    </div>
                    <button data-clear-selection type="button" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50">Poništi izbor</button>
                </div>
                <label class="mb-4 block text-xs font-semibold text-slate-600">Pronađi event
                    <input data-event-search type="search" placeholder="Tim, takmičenje ili ID" class="mt-1 block w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm font-normal outline-none focus:border-[#315fae]">
                </label>
                <div class="grid max-h-[65vh] gap-3 overflow-y-auto pr-1 sm:grid-cols-2">
                    @forelse ($events as $event)
                        <button data-event-option data-event-id="{{ $event->id }}" data-event-name="{{ $event->home_team }} — {{ $event->away_team }}" data-search="{{ mb_strtolower($event->id.' '.$event->competition.' '.$event->home_team.' '.$event->away_team) }}" type="button" aria-pressed="false" class="min-w-0 touch-pan-y select-none rounded-xl border border-slate-200 bg-slate-50 p-4 text-left transition hover:border-[#315fae] hover:bg-[#f1f5ff] focus-visible:outline-2 focus-visible:outline-[#315fae]">
                            <span class="flex items-start justify-between gap-2">
                                <span class="text-[11px] font-bold uppercase tracking-wide text-[#6b84b3]">{{ $event->competition }}</span>
                                <span class="rounded-md bg-white px-2 py-0.5 text-[10px] font-bold text-slate-500">#{{ $event->id }}</span>
                            </span>
                            <span class="mt-2 block text-sm font-bold text-[#102447]">{{ $event->home_team }} — {{ $event->away_team }}</span>
                            <span class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                                <span>{{ $event->kickoff_at->format('d.m.Y. H:i') }}</span>
                                <span>· {{ $event->status->label() }}</span>
                                <span>· {{ $event->stream_url || $event->stream_id ? 'Video izvor' : 'Bez video izvora' }}</span>
                            </span>
                        </button>
                    @empty
                        <p class="rounded-lg border border-dashed border-slate-200 p-8 text-center text-sm text-slate-500 sm:col-span-2">Još nema eventa. Kreirajte ih u Events delu aplikacije.</p>
                    @endforelse
                </div>
                <p data-search-empty hidden class="mt-4 text-sm text-slate-500">Nema eventa koji odgovaraju pretrazi.</p>
            </section>

            <aside aria-labelledby="manager-list-heading" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:self-start">
                <h2 id="manager-list-heading" class="text-lg font-bold text-[#102447]">Live Manager nalozi</h2>
                <p class="mt-1 text-xs text-slate-500">Trenutna četiri eventa po nalogu.</p>
                <div class="mt-4 space-y-3">
                    @forelse ($managers as $manager)
                        <div class="rounded-xl border border-slate-200 p-3">
                            <div class="flex items-center gap-3">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-[#315fae] text-sm font-bold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr($manager->name, 0, 1)) }}</span>
                                <span class="min-w-0"><span class="block truncate text-sm font-bold text-[#102447]">{{ $manager->name }}</span><span class="block truncate text-xs text-slate-500">{{ $manager->email }}</span></span>
                            </div>
                            <ol class="mt-3 space-y-1 pl-5 text-xs text-slate-600">
                                @forelse ($manager->liveMonitoringEvents as $assignedEvent)
                                    <li class="list-decimal">{{ $assignedEvent->home_team }} — {{ $assignedEvent->away_team }}</li>
                                @empty
                                    <li class="list-none text-slate-400">Nema dodeljenih eventa.</li>
                                @endforelse
                            </ol>
                        </div>
                    @empty
                        <p class="rounded-lg border border-dashed border-slate-200 p-5 text-center text-sm text-slate-500">Nema Live Manager naloga.</p>
                    @endforelse
                </div>
            </aside>
        </div>

        <dialog data-manager-dialog class="m-auto w-[min(34rem,calc(100%-2rem))] rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl backdrop:bg-[#102447]/60">
            <div class="border-b border-slate-100 px-6 py-5">
                <div class="flex items-start justify-between gap-4">
                    <div><h2 class="text-xl font-bold text-[#102447]">Dodeli četiri eventa</h2><p class="mt-1 text-sm text-slate-500">Izaberite Live Manager nalog. Postojeća dodela tog naloga biće zamenjena.</p></div>
                    <button data-close-dialog type="button" aria-label="Zatvori" class="rounded-lg px-2 text-2xl text-slate-400 hover:bg-slate-100">×</button>
                </div>
                <ol data-selected-events class="mt-4 grid gap-1 pl-5 text-xs text-slate-700 sm:grid-cols-2"></ol>
            </div>
            <form method="POST" action="{{ route('admin.live-monitoring.store') }}" class="p-6">
                @csrf
                <div data-event-inputs></div>
                <p class="mb-3 text-xs font-bold uppercase tracking-wide text-slate-500">Dodeli nalogu</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    @forelse ($managers as $manager)
                        <button type="submit" name="manager_id" value="{{ $manager->id }}" class="flex items-center gap-3 rounded-xl border border-slate-200 p-3 text-left hover:border-[#315fae] hover:bg-[#f1f5ff] focus-visible:outline-2 focus-visible:outline-[#315fae]">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-[#315fae] text-base font-bold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr($manager->name, 0, 1)) }}</span>
                            <span class="min-w-0"><span class="block truncate text-sm font-semibold text-[#102447]">{{ $manager->name }}</span><span class="block truncate text-xs text-slate-500">{{ $manager->email }}</span></span>
                        </button>
                    @empty
                        <p class="text-sm text-slate-500 sm:col-span-2">Nema Live Manager naloga za dodelu.</p>
                    @endforelse
                </div>
            </form>
        </dialog>
    </main>
</body>
</html>
