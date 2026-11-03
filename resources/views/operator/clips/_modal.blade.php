    <dialog id="clip-{{ $clip->id }}-modal" @if ((string) request()->query('clip') === (string) $clip->id || (string) old('clip_modal_id') === (string) $clip->id || (string) session('open_clip_modal') === (string) $clip->id) data-auto-open @endif aria-label="Fine cut: {{ $clip->title() }}" class="m-auto h-[min(98dvh,900px)] w-[min(98vw,90rem)] overflow-y-auto rounded-2xl border border-[#38264f] bg-[#0d0918] p-0 shadow-[0_28px_80px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/85 backdrop:backdrop-blur-sm">
        <div class="relative h-full">
            <button type="button" data-close-modal aria-label="Zatvori pregled" class="absolute right-4 top-4 z-30 flex size-9 items-center justify-center rounded-full border border-white/10 bg-[#2a1e3b] text-[#d7cdea] shadow-lg transition hover:bg-[#3a2855] hover:text-white focus-visible:outline-2 focus-visible:outline-[#c8ff45]">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-5" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
            @include('operator.clips._detail', ['clip' => $clip])
        </div>
    </dialog>
