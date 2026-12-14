@extends('layouts.operator')

@section('content')
    <div data-admin-live-monitoring class="w-full pb-8 text-white">
        <div class="mb-7 flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="mt-2 text-3xl font-bold text-white">Dodela eventa za četiri streama</h1>
                <p class="mt-2 text-sm text-[#bcb4ca]">Zadržite klik na prvom eventu, zatim izaberite još tri. Izaberite Live Manager nalog u prozoru koji se otvori.</p>
            </div>
            <a href="{{ route('admin') }}" class="rounded-xl border border-[#c8ff45]/35 bg-[#c8ff45]/10 px-4 py-2 text-sm font-semibold text-[#d5ff62] transition hover:bg-[#c8ff45]/20 focus-visible:outline-2 focus-visible:outline-[#c8ff45]">← Podešavanja eventa</a>
        </div>

        @if (session('status'))<div role="status" class="mb-5 rounded-xl border border-[#c8ff45]/35 bg-[#c8ff45]/10 px-4 py-3 text-sm font-medium text-[#d5ff62]">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="mb-5 rounded-xl border border-rose-400/35 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">Dodela nije sačuvana: {{ $errors->first() }}</div>@endif

        <div class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_18rem] xl:gap-5">
            <section aria-labelledby="event-list-heading" class="min-w-0 rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 p-5 shadow-[0_18px_48px_rgba(0,0,0,0.35)]">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="event-list-heading" class="text-lg font-bold text-white">Svi eventi <span class="text-sm font-medium text-[#c8ff45]">({{ $events->count() }})</span></h2>
                        <p data-selection-count class="mt-1 text-xs text-[#bcb4ca]" role="status">Izabrano 0 od 4</p>
                    </div>
                    <button data-clear-selection type="button" class="rounded-lg border border-[#5a466e] bg-[#241a31] px-3 py-2 text-xs font-semibold text-[#e6deef] transition hover:bg-[#3b2950] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Poništi izbor</button>
                </div>
                <label class="mb-4 block text-xs font-semibold text-[#c5b7d8]">Pronađi event
                    <input data-event-search type="search" placeholder="Tim, takmičenje ili ID" class="mt-1 block w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 py-2.5 text-sm font-normal text-white outline-none placeholder:text-[#9e92ad] focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                </label>
                <div class="grid max-h-[65vh] gap-3 overflow-y-auto pr-1 sm:grid-cols-2 xl:grid-cols-3">
                    @forelse ($events as $event)
                        <button data-event-option data-event-id="{{ $event->id }}" data-event-name="{{ $event->home_team }} — {{ $event->away_team }}" data-search="{{ mb_strtolower($event->id.' '.$event->competition.' '.$event->home_team.' '.$event->away_team) }}" type="button" aria-pressed="false" class="min-w-0 touch-pan-y select-none rounded-xl border border-[#4d3d63] bg-[#21172d] p-4 text-left transition hover:border-[#c8ff45]/70 hover:bg-[#2a1d3b] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">
                            <span class="flex items-start justify-between gap-2">
                                <span class="text-[11px] font-bold uppercase tracking-wide text-[#c8ff45]">{{ $event->competition }}</span>
                                <span class="rounded-md border border-white/10 bg-[#171120] px-2 py-0.5 text-[10px] font-bold text-[#bcb4ca]">#{{ $event->id }}</span>
                            </span>
                            <span class="mt-2 block text-sm font-bold text-white">{{ $event->home_team }} — {{ $event->away_team }}</span>
                            @if ($assignedTo->has($event->id))
                                <span class="mt-2 block text-xs font-semibold text-[#c8ff45]">Dodeljen: {{ $assignedTo->get($event->id) }}</span>
                            @endif
                            <span class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-[#bcb4ca]">
                                <span>{{ $event->kickoff_at->format('d.m.Y. H:i') }}</span>
                                <span>· {{ $event->status->label() }}</span>
                                <span>· {{ $event->stream_url || $event->stream_id ? 'Video izvor' : 'Bez video izvora' }}</span>
                            </span>
                        </button>
                    @empty
                        <p class="rounded-xl border border-dashed border-[#514762] bg-[#140f21]/90 p-8 text-center text-sm text-[#bcb4ca] sm:col-span-2 xl:col-span-3">Još nema eventa. Kreirajte ih u Events delu aplikacije.</p>
                    @endforelse
                </div>
                <p data-search-empty hidden class="mt-4 text-sm text-[#bcb4ca]">Nema eventa koji odgovaraju pretrazi.</p>
            </section>

            <aside aria-labelledby="manager-list-heading" class="rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 p-5 shadow-[0_18px_48px_rgba(0,0,0,0.35)] lg:self-start">
                <h2 id="manager-list-heading" class="text-lg font-bold text-white">Live Manager nalozi</h2>
                <p class="mt-1 text-xs text-[#bcb4ca]">Trenutna četiri eventa po nalogu.</p>
                <ul class="mt-4 max-h-[65vh] divide-y divide-white/10 overflow-y-auto">
                    @forelse ($managers as $manager)
                        <li class="py-3 first:pt-0 last:pb-0">
                            <div class="flex items-center gap-3">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full border border-[#c8ff45]/35 bg-[#c8ff45]/10 text-sm font-bold text-[#c8ff45]" aria-hidden="true">{{ mb_strtoupper(mb_substr($manager->name, 0, 1)) }}</span>
                                <span class="min-w-0"><span class="block truncate text-sm font-bold text-white">{{ $manager->name }}</span><span class="block truncate text-xs text-[#bcb4ca]">{{ $manager->email }}</span></span>
                            </div>
                            <ol class="mt-2 space-y-1 pl-12 text-xs text-[#d0cadb]">
                                @forelse ($manager->liveMonitoringEvents as $assignedEvent)
                                    <li class="list-decimal">{{ $assignedEvent->home_team }} — {{ $assignedEvent->away_team }}</li>
                                @empty
                                    <li class="list-none text-[#9e92ad]">Nema dodeljenih eventa.</li>
                                @endforelse
                            </ol>
                        </li>
                    @empty
                        <li class="rounded-xl border border-dashed border-[#514762] bg-[#140f21]/90 p-5 text-center text-sm text-[#bcb4ca]">Nema Live Manager naloga.</li>
                    @endforelse
                </ul>
            </aside>
        </div>

        <dialog data-manager-dialog class="m-auto w-[min(34rem,calc(100%-2rem))] rounded-2xl border border-[#5c426e] bg-[#171120] p-0 text-white shadow-2xl backdrop:bg-black/75">
            <div class="border-b border-white/10 px-6 py-5">
                <div class="flex items-start justify-between gap-4">
                    <div><h2 class="text-xl font-bold text-white">Dodeli četiri eventa</h2><p class="mt-1 text-sm text-[#bcb4ca]">Postojeća dodela izabranog naloga biće zamenjena. Zauzeti streamovi se premeštaju sa prethodnog naloga.</p></div>
                    <button data-close-dialog type="button" aria-label="Zatvori" class="rounded-lg px-2 text-2xl text-[#bcb4ca] hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-[#c8ff45]">×</button>
                </div>
                <ol data-selected-events class="mt-4 grid gap-1 pl-5 text-xs text-[#e6deef] sm:grid-cols-2"></ol>
            </div>
            <form method="POST" action="{{ route('admin.live-monitoring.store') }}" class="p-6">
                @csrf
                <div data-event-inputs></div>
                <p class="mb-3 text-xs font-bold uppercase tracking-wide text-[#c8ff45]">Dodeli nalogu</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    @forelse ($managers as $manager)
                        <button type="submit" name="manager_id" value="{{ $manager->id }}" class="flex items-center gap-3 rounded-xl border border-[#514762] bg-[#21172d] p-3 text-left transition hover:border-[#c8ff45] hover:bg-[#2a1d3b] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-full border border-[#c8ff45]/35 bg-[#c8ff45]/10 text-base font-bold text-[#c8ff45]" aria-hidden="true">{{ mb_strtoupper(mb_substr($manager->name, 0, 1)) }}</span>
                            <span class="min-w-0"><span class="block truncate text-sm font-semibold text-white">{{ $manager->name }}</span><span class="block truncate text-xs text-[#bcb4ca]">{{ $manager->email }}</span></span>
                        </button>
                    @empty
                        <p class="text-sm text-[#bcb4ca] sm:col-span-2">Nema Live Manager naloga za dodelu.</p>
                    @endforelse
                </div>
            </form>
        </dialog>
    </div>
@endsection
