<section data-admin-event-assignment data-assignment-saved="{{ session('assignment_saved') ? 'true' : 'false' }}" class="mt-8 rounded-2xl border border-[#49345f] bg-[#110b1d]/90 p-4 text-white sm:p-6" aria-labelledby="all-events-heading">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h2 id="all-events-heading" class="text-xl font-bold">Svi eventi <span class="text-[#d5ff62]">({{ $events->total() }})</span></h2>
            <p class="mt-1 text-xs text-[#bcb4ca]">Dvaput kliknite na karticu ili zadržite pritisak da je izaberete za dodelu operatoru.</p>
        </div>
        <form method="GET" action="{{ route('admin.events.create') }}" class="flex w-full gap-2 sm:w-auto">
            <input type="hidden" name="mode" value="{{ $mode }}">
            <label for="admin-event-search" class="sr-only">Pronađi event</label>
            <input id="admin-event-search" name="q" value="{{ $search }}" placeholder="Tim, liga ili ID" class="min-w-0 flex-1 rounded-lg border border-[#5b486e] bg-[#241b32] px-3 py-2 text-sm text-white placeholder:text-[#9f92ae] focus:border-[#b46af5] focus:outline-none sm:w-56">
            <button type="submit" class="rounded-lg border border-[#5b486e] px-4 py-2 text-sm font-semibold hover:border-[#d5ff62]">Traži</button>
        </form>
    </div>

    @if ($errors->has('event_ids') || $errors->has('operator_id'))
        <p role="alert" class="mb-4 rounded-lg border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">Dodela nije sačuvana. Proverite izbor eventa i operatora.</p>
    @endif

    @if ($events->isEmpty())
        <p class="rounded-xl border border-dashed border-[#5b486e] px-5 py-10 text-center text-sm text-[#bcb4ca]">Nema eventa za prikaz.</p>
    @else
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($events as $event)
                <button type="button" data-assign-event data-event-id="{{ $event->id }}" aria-pressed="false" class="group relative min-h-36 select-none rounded-xl border border-[#49345f] bg-[#1b132a] p-4 text-left transition hover:border-[#9b56cf] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d5ff62]">
                    <span data-assignment-check class="absolute right-3 top-3 hidden size-6 items-center justify-center rounded-full bg-[#d5ff62] text-sm font-black text-[#171321]" aria-hidden="true">✓</span>
                    <span class="block pr-8 text-[10px] font-bold uppercase tracking-[0.12em] text-[#bb8be2]">{{ $event->sport->label() }} · {{ $event->competition }}</span>
                    <span class="mt-3 block text-sm font-bold text-white">{{ $event->home_team }} - {{ $event->away_team }}</span>
                    <span class="mt-1 block text-xs text-[#bcb4ca]">{{ $event->kickoff_at->copy()->utc()->format('d.m.Y. H:i') }} UTC</span>
                    <span class="mt-4 block border-t border-white/10 pt-3 text-xs {{ $event->operators->isNotEmpty() ? 'text-[#d5ff62]' : 'text-[#a99abb]' }}">{{ $event->operators->first()?->name ?? 'Nije dodeljen operatoru' }}</span>
                </button>
            @endforeach
        </div>
        <div class="mt-5">{{ $events->links() }}</div>
    @endif

    <div data-assignment-toolbar class="sticky bottom-4 z-20 mt-5 hidden items-center justify-between gap-3 rounded-xl border border-[#d5ff62]/40 bg-[#1c142b] px-4 py-3 shadow-2xl">
        <p class="text-sm font-semibold">Izabrano: <span data-assignment-count class="text-[#d5ff62]">0</span></p>
        <div class="flex gap-2">
            <button type="button" data-assignment-clear class="rounded-lg border border-white/20 px-3 py-2 text-xs font-semibold hover:bg-white/10">Poništi</button>
            <button type="button" data-assignment-open class="rounded-lg bg-[#d5ff62] px-4 py-2 text-xs font-bold text-[#171321] hover:bg-[#e2ff91]">Dodeli</button>
        </div>
    </div>

    <dialog data-assignment-dialog class="m-auto w-[min(92vw,460px)] rounded-2xl border border-[#6b319c] bg-[#160e26] p-0 text-white shadow-[0_28px_90px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/80" aria-labelledby="assignment-dialog-heading">
        <div class="flex items-center justify-between border-b border-white/10 px-5 py-4">
            <div>
                <h3 id="assignment-dialog-heading" class="text-lg font-bold">Dodeli evente operatoru</h3>
                <p class="mt-1 text-xs text-[#bcb4ca]">Izabrano: <span data-dialog-count>0</span>. Postojeća dodela ovih eventa biće zamenjena.</p>
            </div>
            <button type="button" data-assignment-close aria-label="Zatvori" class="rounded-lg border border-white/15 px-2.5 py-1 text-xl leading-none hover:bg-white/10">×</button>
        </div>
        <form method="POST" action="{{ route('admin.events.assign') }}" class="p-4 sm:p-5">
            @csrf
            <div data-assignment-inputs></div>
            @forelse ($operators as $operator)
                <button type="submit" name="operator_id" value="{{ $operator->id }}" class="mb-2 flex w-full items-center gap-3 rounded-xl border border-[#49345f] bg-[#241b32] px-3 py-3 text-left transition hover:border-[#d5ff62] hover:bg-[#30213f]">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full border border-[#d5ff62]/40 bg-[#d5ff62]/10 text-sm font-bold text-[#d5ff62]">{{ mb_strtoupper(mb_substr($operator->name, 0, 1)) }}</span>
                    <span class="min-w-0"><span class="block truncate text-sm font-semibold">{{ $operator->name }}</span><span class="block truncate text-xs text-[#bcb4ca]">{{ $operator->email }} · {{ $operator->roleLabel() }}</span></span>
                </button>
            @empty
                <p class="px-3 py-6 text-center text-sm text-[#bcb4ca]">Još nema operatora za dodelu.</p>
            @endforelse
        </form>
    </dialog>
</section>
