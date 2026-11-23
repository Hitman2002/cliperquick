@extends('layouts.operator')

@section('content')
    <a href="{{ route('operator.workspace', ['section' => 'storage-box']) }}" class="inline-flex items-center gap-2 text-sm font-semibold text-[#c8ff45] hover:text-[#e2ff91]">← Nazad u Storage Box</a>
    <header class="mb-7 mt-4 rounded-2xl border border-white/10 bg-[#171120]/90 p-5 shadow-xl sm:p-6">
        <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-[#c8ff45]">{{ $event->competition }}</p>
        <h1 class="mt-2 text-2xl font-bold text-white sm:text-3xl">{{ $event->home_team }} – {{ $event->away_team }} @if ($event->scoreLabel())<span class="text-[#c8ff45]">({{ $event->scoreLabel() }})</span>@endif</h1>
        <p class="mt-2 text-sm text-[#bcb4ca]">{{ $event->kickoff_at->copy()->utc()->format('d.m.Y. H:i') }} UTC · Odobreni klipovi</p>
    </header>

    <section class="mb-7 rounded-2xl border border-white/10 bg-[#171120]/90 p-5 shadow-xl" aria-labelledby="storage-clips-heading">
        <div class="mb-4 flex items-center justify-between gap-3"><h2 id="storage-clips-heading" class="text-lg font-bold text-white">Video klipovi</h2><span class="text-xs text-[#bcb4ca]">{{ $clips->total() }} rezultata</span></div>
        <form method="GET" action="{{ route('operator.storage.show', $event) }}" class="grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))_auto_auto]">
            <label class="text-xs font-semibold text-[#c5b7d8]">Naziv<input type="search" name="search" value="{{ $filters['search'] }}" placeholder="Pretraži klipove..." class="mt-1.5 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-sm text-white placeholder:text-[#9f94ac] focus:border-[#c8ff45] focus:outline-none"></label>
            <label class="text-xs font-semibold text-[#c5b7d8]">Tip<select name="type" class="mt-1.5 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-sm text-white focus:border-[#c8ff45] focus:outline-none"><option value="">Svi tipovi</option>@foreach ($types as $type)<option value="{{ $type->value }}" @selected($filters['type'] === $type->value)>{{ $type->label() }}</option>@endforeach</select></label>
            <label class="text-xs font-semibold text-[#c5b7d8]">Tim<select name="team" class="mt-1.5 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-sm text-white focus:border-[#c8ff45] focus:outline-none"><option value="">Oba tima</option><option value="{{ $event->home_team }}" @selected($filters['team'] === $event->home_team)>{{ $event->home_team }}</option><option value="{{ $event->away_team }}" @selected($filters['team'] === $event->away_team)>{{ $event->away_team }}</option></select></label>
            <label class="text-xs font-semibold text-[#c5b7d8]">Ocena<select name="rating" class="mt-1.5 h-10 w-full rounded-xl border border-[#514762] bg-[#211a2e] px-3 text-sm text-white focus:border-[#c8ff45] focus:outline-none"><option value="">Sve</option>@foreach ([5, 7, 9] as $rating)<option value="{{ $rating }}" @selected($filters['rating'] === $rating)>{{ $rating }}+ zvezdica</option>@endforeach</select></label>
            <button type="submit" class="h-10 rounded-xl bg-[#c8ff45] px-4 text-sm font-bold text-[#171321] transition hover:bg-[#dcff84]">Primeni</button>
            <a href="{{ route('operator.storage.show', $event) }}" class="flex h-10 items-center justify-center rounded-xl border border-white/20 px-4 text-sm font-semibold text-white hover:bg-white/10">Očisti</a>
        </form>
    </section>

    @if ($clips->isEmpty())
        <div class="rounded-2xl border border-white/10 bg-[#171120]/90 px-6 py-16 text-center text-sm text-[#bcb4ca]">Nema klipova za izabrane filtere.</div>
    @else
        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
            @foreach ($clips as $clip)
                @php
                    $remoteFinal = app(\App\Services\FinalHighlightStorage::class)->isRemotePath($clip->video_path);
                    $archived = $clip->video_path && (str_starts_with($clip->video_path, 'approved-clips/') || $remoteFinal);
                    $storedVideoExists = $remoteFinal || ! $clip->video_path || ($archived
                        ? \Illuminate\Support\Facades\Storage::disk('local')->exists($clip->video_path)
                        : \Illuminate\Support\Facades\Storage::disk('public')->exists($clip->video_path));
                    $archivedHls = $archived && str_ends_with($clip->video_path, '.m3u8');
                    $remoteMp4 = $clip->source_video_url && str_ends_with(strtolower(parse_url($clip->source_video_url, PHP_URL_PATH) ?? ''), '.mp4');
                    $videoUrl = ! $storedVideoExists ? null : ($archivedHls ? route('operator.clips.video.hls', [$clip, 'index.m3u8'])
                        : ($archived ? route('operator.clips.video', $clip)
                            : ($clip->video_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($clip->video_path)
                                : ($remoteMp4 ? $clip->source_video_url : null))));
                    $videoStart = $archived || $clip->video_path ? 0 : ($clip->cut_in_seconds ?? 0);
                    $videoEnd = $archived || $clip->video_path ? null : $clip->cut_out_seconds;
                @endphp
                <article class="flex min-w-0 flex-col overflow-hidden rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 shadow-[0_10px_28px_rgba(0,0,0,0.35)]">
                    <x-clip-thumbnail :clip="$clip" theme="neon" />
                    <div class="flex flex-1 flex-col gap-2 p-4">
                        <h3 class="truncate text-sm font-bold text-white" title="{{ $clip->highlightTitle() }}">{{ $clip->highlightTitle() }}</h3>
                        <div class="flex items-center justify-between gap-2 text-xs text-[#bcb4ca]"><span class="truncate">{{ $clip->team_name }}</span><span class="shrink-0 text-[#c8ff45]">★ {{ $clip->rating }}</span></div>
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-[#c5b7d8]">{{ $clip->typeLabel() }}</p>
                        @if ($videoUrl)
                            <button type="button" data-open-modal="storage-clip-{{ $clip->id }}" class="mt-auto flex h-10 items-center justify-center rounded-xl bg-[#c8ff45] text-base font-extrabold text-[#171321] transition hover:bg-[#dcff84]">Pusti klip</button>
                        @else
                            <p class="mt-auto rounded-xl border border-amber-300/20 bg-amber-300/10 px-3 py-2.5 text-center text-xs font-semibold text-amber-200">Video fajl nije dostupan</p>
                        @endif
                    </div>
                </article>
                @if ($videoUrl)
                    <dialog id="storage-clip-{{ $clip->id }}" aria-label="{{ $clip->highlightTitle() }}" class="m-auto w-[min(96vw,65rem)] overflow-hidden rounded-2xl border border-[#5a4670] bg-[#120d1c] p-0 text-white shadow-[0_28px_80px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/85">
                        <div class="flex items-center justify-between gap-3 border-b border-white/10 px-5 py-4"><div class="min-w-0"><p class="truncate text-base font-bold">{{ $clip->highlightTitle() }}</p><p class="mt-1 text-xs text-[#bcb4ca]">{{ $clip->typeLabel() }} · {{ $clip->team_name }}</p></div><button data-close-modal type="button" aria-label="Zatvori video" class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-white/15 text-xl hover:bg-white/10">×</button></div>
                        <video data-storage-video data-source="{{ $videoUrl }}" data-hls="{{ $archivedHls ? '1' : '0' }}" data-start="{{ $videoStart }}" data-end="{{ $videoEnd }}" controls playsinline preload="none" class="aspect-video w-full bg-black"></video>
                        <p data-storage-error hidden class="px-5 py-3 text-sm text-rose-200"></p>
                    </dialog>
                @endif
            @endforeach
        </div>
        <div class="mt-7">{{ $clips->links() }}</div>
    @endif
@endsection
