<section data-admin-event-assignment data-assignment-saved="{{ session('assignment_saved') ? 'true' : 'false' }}" class="text-white" aria-label="Eventi za dodelu">
    @if ($errors->has('event_ids') || $errors->has('operator_id'))
        <p role="alert" class="mb-4 rounded-lg border border-rose-400/30 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">Dodela nije sačuvana. Proverite izbor eventa i operatora.</p>
    @endif

    @if ($events->isEmpty())
        <p class="rounded-xl border border-dashed border-[#5b486e] px-5 py-10 text-center text-sm text-[#bcb4ca]">Nema eventa za prikaz.</p>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($events as $event)
                <div class="flex min-w-0 flex-col overflow-hidden rounded-2xl border border-[#5a466e] bg-[#120d1c]/95 shadow-[0_8px_24px_rgba(0,0,0,0.35)]">
                <button type="button" data-assign-event data-event-id="{{ $event->id }}" aria-pressed="false" class="group relative flex min-w-0 flex-1 select-none flex-col text-left transition hover:border-[#d5ff62]/70 hover:shadow-[0_0_22px_rgba(213,255,98,0.12)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d5ff62]">
                    <x-event-poster :event="$event" size="sm" theme="neon" />
                    <span data-assignment-check class="absolute left-2 top-2 z-20 hidden size-6 items-center justify-center rounded-full border-2 border-[#171120] bg-[#d5ff62] text-sm font-black text-[#171321] shadow-md" aria-hidden="true">✓</span>
                    <span class="flex w-full flex-1 flex-col gap-2 border-t border-white/10 px-4 py-4">
                        <span class="text-[10px] font-bold uppercase tracking-[0.16em] text-[#bcb4ca]">{{ $event->sport->label() }} · {{ $event->competition }}</span>
                        <span class="truncate text-sm font-bold text-white" title="{{ $event->home_team }} - {{ $event->away_team }}">{{ $event->home_team }} - {{ $event->away_team }}</span>
                        <span class="text-xs text-[#bcb4ca]">{{ $event->kickoff_at->copy()->utc()->format('d.m.Y. H:i') }} UTC</span>
                        <span class="mt-auto flex flex-wrap items-center justify-between gap-2 pt-2 text-xs">
                            <span class="{{ $event->operators->isNotEmpty() ? 'font-semibold text-[#d5ff62]' : 'text-[#bcb4ca]' }}">{{ $event->operators->isNotEmpty() ? 'Dodeljen: '.$event->operators->first()->name : 'Nije dodeljen operatoru' }}</span>
                            <span class="rounded-md border border-white/10 bg-[#171120] px-2 py-0.5 text-[10px] font-bold text-[#bcb4ca]">#{{ $event->id }}</span>
                        </span>
                    </span>
                </button>
                <form method="POST" action="{{ route('admin.events.stream.update', $event) }}" class="space-y-2 border-t border-white/10 p-3">
                    @csrf
                    @method('PATCH')
                    <label for="event-stream-{{ $event->id }}" class="block text-xs font-semibold text-[#bcb4ca]">HLS izvor</label>
                    <input id="event-stream-{{ $event->id }}" name="stream_url" type="url" value="{{ $event->stream_url }}" placeholder="https://…/index.m3u8" class="w-full rounded-lg border border-[#5a466e] bg-[#241b32] px-3 py-2 text-xs text-white placeholder:text-[#9f92ae] focus:border-[#d5ff62] focus:outline-none">
                    <button type="submit" class="rounded-lg border border-[#5a466e] px-3 py-2 text-xs font-semibold text-white hover:border-[#d5ff62]">Sačuvaj izvor</button>
                </form>
                </div>
            @endforeach
        </div>
        <div class="mt-5">{{ $events->links() }}</div>
    @endif

    <div data-assignment-toolbar role="toolbar" aria-label="Dodela izabranih eventa" class="fixed bottom-5 left-1/2 z-40 hidden w-max max-w-[calc(100vw-2rem)] -translate-x-1/2 items-center gap-2 rounded-2xl border border-[#5a466e] bg-[#171120]/95 p-2 text-white shadow-[0_16px_45px_rgba(0,0,0,0.55)] backdrop-blur-md">
        <button type="button" data-assignment-open class="flex min-h-10 items-center gap-2 rounded-xl bg-[#d5ff62] px-4 py-2 text-xs font-bold text-[#171321] transition hover:bg-[#e2ff91] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d5ff62]">
            Dodeli <span data-assignment-count class="flex size-5 items-center justify-center rounded-full bg-[#171321] text-[11px] font-black text-[#d5ff62]">0</span>
        </button>
        <button type="button" data-assignment-clear class="min-h-10 rounded-xl border border-[#5a466e] bg-[#241a31] px-4 py-2 text-xs font-semibold text-[#e6deef] transition hover:bg-[#3b2950] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d5ff62]">Poništi izbor</button>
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
