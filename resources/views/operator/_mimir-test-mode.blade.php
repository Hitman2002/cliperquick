<section class="max-w-4xl rounded-2xl border border-slate-200 bg-white p-6 text-slate-900 shadow-sm sm:p-8" aria-labelledby="mimir-test-heading">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <h1 id="mimir-test-heading" class="text-xl font-bold">Mimir test režim</h1>
        <span role="status" class="rounded-full px-3 py-1 text-sm font-semibold {{ $mimirTestEnabled ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600' }}">{{ $mimirTestEnabled ? 'Uključen' : 'Isključen' }}</span>
    </div>
    <p class="mt-4 text-sm leading-6 text-slate-600">Kada je uključen, svaki novi Mimir MP4 automatski dobija 20 različitih test događaja iz fudbalske liste. Merimo trajanje videa i biramo nasumične intervale koji se ne preklapaju i ostaju unutar snimka.</p>
    <p class="mt-2 text-sm leading-6 text-slate-600">Svih 20 događaja šaljemo odmah nakon merenja, sa primljenim Mimir ID-jem. Imena počinju sa TEST. Režim važi za celu aplikaciju; isključivanje zaustavlja preostala slanja. Ponovljeni prijem istog ID-ja ne šalje događaje ponovo.</p>
    @error('enabled')<p role="alert" class="mt-4 text-sm font-semibold text-rose-700">{{ $message }}</p>@enderror
    <form method="POST" action="{{ route('operator.settings.mimir-test-mode.update') }}" class="mt-6">
        @csrf
        @method('PATCH')
        <input type="hidden" name="enabled" value="{{ $mimirTestEnabled ? '0' : '1' }}">
        <button type="submit" class="rounded-xl px-5 py-3 text-sm font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#315fae] {{ $mimirTestEnabled ? 'bg-slate-900 text-white hover:bg-slate-700' : 'bg-[#315fae] text-white hover:bg-[#244d93]' }}">{{ $mimirTestEnabled ? 'Isključi test režim' : 'Uključi test režim' }}</button>
    </form>
</section>

<section class="mt-6 max-w-4xl rounded-2xl border border-slate-200 bg-white p-6 text-slate-900 shadow-sm sm:p-8" aria-labelledby="mimir-test-results-heading">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 id="mimir-test-results-heading" class="text-lg font-bold">Poslednji testovi</h2>
        <a href="{{ route('operator.workspace', ['section' => 'settings']) }}" class="rounded-lg px-3 py-2 text-sm font-semibold text-[#315fae] hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-[#315fae]">Osveži rezultate</a>
    </div>
    <div class="mt-4 divide-y divide-slate-200">
        @forelse ($mimirTestRecordings as $recording)
            <article class="py-4">
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <h3 class="min-w-0 break-all font-semibold">Mimir ID: {{ $recording->mimir_id }}</h3>
                    <span>{{ match ($recording->test_status) { 'queued' => 'Čeka obradu', 'processing' => 'Obrada', 'completed' => 'Poslato '.count(array_filter($recording->test_highlights ?? [], fn (array $highlight): bool => $highlight['sent'])).'/'.count($recording->test_highlights ?? []), 'cancelled' => 'Zaustavljeno', default => 'Greška' } }}</span>
                </div>
                @if ($recording->test_duration_ms !== null)
                    <p class="mt-2 text-sm text-slate-600">Trajanje videa: {{ number_format($recording->test_duration_ms / 1000, 3, ',', '.') }} s</p>
                @endif
                @if ($recording->test_error)<p role="alert" class="mt-2 text-sm text-rose-700">{{ $recording->test_error }}</p>@endif
                <ul class="mt-2 space-y-2 text-sm text-slate-600">
                    @foreach ($recording->test_highlights ?? [] as $highlight)
                        <li class="flex flex-wrap justify-between gap-2">
                            <span>{{ $highlight['payload']['hl_name'] }} · {{ number_format($highlight['payload']['start'] / 1000, 3, ',', '.') }}–{{ number_format($highlight['payload']['end'] / 1000, 3, ',', '.') }} s</span>
                            <span class="{{ $highlight['error'] ? 'text-rose-700' : 'text-slate-600' }}">{{ $highlight['sent'] ? 'Poslato' : ($highlight['error'] ?? 'Nije poslato') }}</span>
                        </li>
                    @endforeach
                </ul>
            </article>
        @empty
            <p class="py-4 text-sm text-slate-500">Još nema testova. Uključi režim i pošalji novi MP4 sa Mimir-a.</p>
        @endforelse
    </div>
</section>
