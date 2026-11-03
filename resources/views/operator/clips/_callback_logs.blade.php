<section class="mb-6 overflow-hidden rounded-xl border border-white/10 bg-[#171120]/95 shadow-sm" aria-labelledby="streamcut-log-heading">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-5 py-4">
        <div class="flex items-center gap-3">
            <span class="flex h-8 w-8 items-center justify-center rounded-md bg-[#d5ff62]/10 text-[#d5ff62]" aria-hidden="true">⇣</span>
            <div>
                <h2 id="streamcut-log-heading" class="text-sm font-bold text-white">Prijem od Streamcuta</h2>
                <p class="text-xs text-[#bcb4ca]">{{ $callbackLogs->total() }} potpisanih poruka · najnovije prve</p>
            </div>
        </div>
        <a href="{{ request()->fullUrl() }}" class="rounded-md border border-white/20 px-3 py-1.5 text-xs font-semibold text-white hover:bg-white/10">Osveži</a>
    </div>

    @forelse ($callbackLogs as $entry)
        @php
            $decodedPayload = json_decode($entry->payload, true);
            $payloadDisplay = is_array($decodedPayload)
                ? json_encode($decodedPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : $entry->payload;
            $decodedResponse = $entry->response ? json_decode($entry->response, true) : null;
            $responseDisplay = is_array($decodedResponse)
                ? json_encode($decodedResponse, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : $entry->response;
        @endphp
        <details class="group border-b border-white/10 last:border-b-0">
            <summary class="flex cursor-pointer list-none flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3 hover:bg-white/5 [&::-webkit-details-marker]:hidden">
                <span class="w-36 shrink-0 font-mono text-xs text-[#bcb4ca]">{{ \Carbon\CarbonImmutable::parse($entry->received_at, 'UTC')->utc()->format('d.m. H:i:s') }} UTC</span>
                <span class="min-w-40 flex-1 truncate text-sm font-semibold text-white">{{ $entry->event_name ?: 'Neispravan JSON' }}</span>
                <span class="text-xs text-[#bcb4ca]">{{ $entry->home_team }} – {{ $entry->away_team }} · #{{ $entry->event_id }}</span>
                <span class="rounded px-2 py-0.5 font-mono text-xs font-bold {{ $entry->http_status === 202 ? 'bg-emerald-50 text-emerald-700' : ($entry->http_status >= 500 ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700') }}">{{ $entry->http_status ?? 'U toku' }}</span>
                <span class="text-[#bcb4ca] group-open:rotate-180" aria-hidden="true">⌄</span>
            </summary>
            <div class="grid gap-4 border-t border-white/10 bg-[#100b1a] px-5 py-4 lg:grid-cols-2">
                <div class="min-w-0 space-y-2">
                    <div class="flex flex-wrap gap-x-4 gap-y-1 font-mono text-[11px] text-[#bcb4ca]">
                        <span>Job: {{ $entry->job_id ?? '—' }}</span>
                        <span>Seq: {{ $entry->seq ?? '—' }}</span>
                        <span>Delivery: {{ $entry->delivery_id }}</span>
                    </div>
                    <h3 class="text-xs font-bold uppercase tracking-wide text-[#bcb4ca]">Primljeni JSON</h3>
                    <pre class="max-h-80 overflow-auto rounded-md bg-[#0e1c34] p-4 text-[11px] leading-5 text-slate-100">{{ $payloadDisplay }}</pre>
                </div>
                <div class="min-w-0 space-y-2">
                    <h3 class="text-xs font-bold uppercase tracking-wide text-[#bcb4ca]">Naš odgovor</h3>
                    <pre class="max-h-80 overflow-auto rounded-md bg-[#0d0a17] p-4 text-[11px] leading-5 text-slate-100 ring-1 ring-white/10">{{ $responseDisplay ?? ($entry->http_status === 202 ? 'Raniji prijem: odgovor nije bio sačuvan.' : 'Obrada je u toku.') }}</pre>
                </div>
            </div>
        </details>
    @empty
        <p class="px-5 py-6 text-sm text-[#bcb4ca]">Još nema primljenih Streamcut poruka za Combo.</p>
    @endforelse

    @if ($callbackLogs->hasPages())
        <div class="border-t border-white/10 px-5 py-3">{{ $callbackLogs->links() }}</div>
    @endif
</section>
