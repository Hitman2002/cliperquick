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

    @include('operator.events._form')
</dialog>
