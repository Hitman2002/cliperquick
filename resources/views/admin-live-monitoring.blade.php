@extends('layouts.operator')

@section('content')
    <div data-admin-live-monitoring class="w-full pb-8 text-white">
        <div class="mb-4 flex justify-end">
            <a href="{{ route('operator.workspace', ['section' => 'events']) }}" class="rounded-xl border border-[#c8ff45]/35 bg-[#c8ff45]/10 px-4 py-2 text-sm font-semibold text-[#d5ff62] transition hover:bg-[#c8ff45]/20 focus-visible:outline-2 focus-visible:outline-[#c8ff45]">← Events</a>
        </div>

        @if (session('status'))<div role="status" class="mb-5 rounded-xl border border-[#c8ff45]/35 bg-[#c8ff45]/10 px-4 py-3 text-sm font-medium text-[#d5ff62]">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="mb-5 rounded-xl border border-rose-400/35 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">Dodela nije sačuvana: {{ $errors->first() }}</div>@endif

        <div class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_18rem] xl:gap-5">
            <section aria-labelledby="event-list-heading" class="min-w-0 rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 p-5 shadow-[0_18px_48px_rgba(0,0,0,0.35)]">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="event-list-heading" class="text-lg font-bold text-white"><span data-event-list-title>Svi eventi</span> <span data-event-list-count class="text-sm font-medium text-[#c8ff45]">({{ $events->count() }})</span></h2>
                        <p data-selection-count class="mt-1 text-xs text-[#bcb4ca]" role="status">Izabrano 0 od 4</p>
                    </div>
                    <button data-clear-selection type="button" class="rounded-lg border border-[#5a466e] bg-[#241a31] px-3 py-2 text-xs font-semibold text-[#e6deef] transition hover:bg-[#3b2950] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Poništi izbor</button>
                </div>
                <label class="mb-4 block text-xs font-semibold text-[#c5b7d8]">Pronađi event
                    <input data-event-search type="search" placeholder="Tim, takmičenje ili ID" class="mt-1 block w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 py-2.5 text-sm font-normal text-white outline-none placeholder:text-[#9e92ad] focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                </label>
                <div class="mb-4 flex flex-wrap gap-2" role="group" aria-label="Prikaz eventa">
                    <button data-assignment-filter="all" type="button" aria-pressed="true" class="rounded-lg border border-[#c8ff45] bg-[#c8ff45]/15 px-3 py-1.5 text-xs font-semibold text-[#d5ff62] transition hover:border-[#c8ff45] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Svi ({{ $events->count() }})</button>
                    <button data-assignment-filter="assigned" type="button" aria-pressed="false" class="rounded-lg border border-[#5a466e] bg-[#241a31] px-3 py-1.5 text-xs font-semibold text-[#e6deef] transition hover:border-[#c8ff45] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Dodeljeni ({{ $assignedTo->count() }})</button>
                    <button data-assignment-filter="unassigned" type="button" aria-pressed="false" class="rounded-lg border border-[#5a466e] bg-[#241a31] px-3 py-1.5 text-xs font-semibold text-[#e6deef] transition hover:border-[#c8ff45] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Nedodeljeni ({{ $events->count() - $assignedTo->count() }})</button>
                </div>
                <div class="grid max-h-[65vh] gap-3 overflow-y-auto p-2 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                    @forelse ($events as $event)
                        <button data-event-option data-event-id="{{ $event->id }}" data-assigned-manager-id="{{ $assignedManagerIds->get($event->id) }}" data-event-name="{{ $event->home_team }} - {{ $event->away_team }}" data-search="{{ mb_strtolower($event->id.' '.$event->competition.' '.$event->home_team.' '.$event->away_team) }}" type="button" aria-pressed="false" class="group relative flex min-w-0 touch-pan-y select-none flex-col overflow-hidden rounded-2xl border border-[#5a466e] bg-[#120d1c]/95 text-left shadow-[0_8px_24px_rgba(0,0,0,0.35)] transition hover:border-[#c8ff45]/70 hover:shadow-[0_0_22px_rgba(213,255,98,0.12)] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">
                            <x-event-poster :event="$event" size="sm" theme="neon" :cached-images="true" />
                            <span aria-hidden="true" class="pointer-events-none absolute left-1 top-1 z-20 hidden size-6 items-center justify-center rounded-full border-2 border-[#171120] bg-[#c8ff45] text-[#171120] shadow-md group-aria-pressed:flex">
                                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="3" class="size-3.5"><path d="m4 10 4 4 8-8"/></svg>
                            </span>
                            <span class="flex w-full flex-1 flex-col gap-2 border-t border-white/10 px-4 py-4">
                                <span class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#bcb4ca]">{{ $event->sport->label() }} · {{ $event->competition }}</span>
                                <span class="truncate text-sm font-bold text-white" title="{{ $event->home_team }} — {{ $event->away_team }}">{{ $event->home_team }} — {{ $event->away_team }}</span>
                                <span class="text-xs text-[#bcb4ca]">{{ $event->kickoff_at->copy()->utc()->format('d.m.Y. H:i') }} UTC</span>
                                <span class="mt-auto flex flex-wrap items-center justify-between gap-2 pt-2 text-xs">
                                    <span class="{{ $assignedTo->has($event->id) ? 'font-semibold text-[#c8ff45]' : 'text-[#bcb4ca]' }}">{{ $assignedTo->has($event->id) ? 'Dodeljen: '.$assignedTo->get($event->id) : 'Slobodan za dodelu' }}</span>
                                    <span class="rounded-md border border-white/10 bg-[#171120] px-2 py-0.5 text-[10px] font-bold text-[#bcb4ca]">#{{ $event->id }}</span>
                                </span>
                            </span>
                        </button>
                    @empty
                        <p class="rounded-xl border border-dashed border-[#514762] bg-[#140f21]/90 p-8 text-center text-sm text-[#bcb4ca] sm:col-span-2">Još nema eventa. Kreirajte ih u Events delu aplikacije.</p>
                    @endforelse
                </div>
                <p data-search-empty hidden class="mt-4 text-sm text-[#bcb4ca]">Nema eventa za izabrani prikaz.</p>
            </section>

            <aside aria-labelledby="manager-list-heading" class="rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 p-5 shadow-[0_18px_48px_rgba(0,0,0,0.35)] lg:self-start">
                <h2 id="manager-list-heading" class="text-lg font-bold text-white">Live Manager nalozi</h2>
                <ul class="mt-4 max-h-[65vh] divide-y divide-white/10 overflow-y-auto">
                    @forelse ($managers as $manager)
                        <li class="py-3 first:pt-0 last:pb-0">
                            <button data-manager-filter data-manager-id="{{ $manager->id }}" data-manager-name="{{ $manager->name }}" type="button" aria-pressed="false" class="flex w-full items-center gap-3 rounded-xl px-2 py-2 text-left transition hover:bg-[#2a1d3b] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full border border-[#c8ff45]/35 bg-[#c8ff45]/10 text-sm font-bold text-[#c8ff45]" aria-hidden="true">{{ mb_strtoupper(mb_substr($manager->name, 0, 1)) }}</span>
                                <span class="min-w-0 flex-1"><span class="block truncate text-sm font-bold text-white">{{ $manager->name }}</span><span class="block truncate text-xs text-[#bcb4ca]">{{ $manager->email }}</span></span>
                                <span class="rounded-md bg-[#c8ff45]/10 px-2 py-1 text-xs font-semibold text-[#c8ff45]">{{ $manager->liveMonitoringEvents->count() }}</span>
                            </button>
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
                <ol data-selected-events class="mt-4 grid gap-2 text-[#e6deef]"></ol>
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
