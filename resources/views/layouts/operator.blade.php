<!doctype html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $current['title'] }} · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('cliperquick-favicon.png') }}">
    @php($backgroundUrl = route('operator.background', ['v' => filemtime(public_path('operator-neon-background.png'))]))
    <link rel="preload" as="image" href="{{ $backgroundUrl }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php($neonSection = in_array($section, ['events', 'clipers-combo', 'storage-box', 'profile', 'srt-monitor', 'live-monitoring', 'live-monitoring-center', 'administration', 'admin-event-create', 'admin-live-monitoring'], true))
<body class="min-h-screen bg-[#0b0515] font-sans antialiased {{ $neonSection ? 'text-white' : 'text-slate-900' }}">
    <div id="operator-shell" class="operator-shell min-h-screen bg-cover bg-center bg-fixed md:grid" style="background-image: url('{{ $backgroundUrl }}')">
        @if (session('status'))
            <div data-status-toast role="status" aria-live="polite" class="fixed left-4 right-4 top-4 z-[100] flex items-start gap-3 rounded-xl border px-4 py-3 text-sm font-semibold shadow-[0_16px_45px_rgba(0,0,0,0.45)] transition duration-300 sm:left-auto sm:right-6 sm:w-auto sm:max-w-sm {{ $neonSection ? 'border-[#c8ff45]/40 bg-[#1b1429] text-[#e2ffad]' : 'border-emerald-200 bg-white text-emerald-800' }}">
                <span class="mt-0.5 text-[#c8ff45]" aria-hidden="true">✓</span>
                <span class="min-w-0 flex-1">{{ session('status') }}</span>
                <button data-status-toast-close type="button" aria-label="Zatvori obaveštenje" class="-mr-1 -mt-1 rounded-md px-1.5 py-0.5 text-lg leading-none opacity-70 hover:opacity-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#c8ff45]">×</button>
            </div>
        @endif
        <aside class="relative z-20 flex flex-col border-r border-white/5 bg-[#0b0613]/85 text-white md:sticky md:top-0 md:h-screen md:min-h-[620px]" aria-label="Operator meni">
            <div class="sidebar-brand-row flex items-center justify-between gap-1 px-5 py-5 md:py-4">
                <button id="sidebar-toggle" type="button" class="sidebar-brand flex min-w-0 items-center gap-2 rounded-xl text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-[#d5ff62]" aria-label="Skupi meni" aria-expanded="true" aria-controls="operator-navigation" title="Skupi meni">
                    <img src="{{ asset('cliperquick-logo-speed-lines.png') }}" alt="CliperQuick" class="sidebar-label h-10 w-36 object-cover object-center">
                    <span class="sidebar-collapsed-logo hidden h-9 w-9 items-center justify-center rounded-xl bg-[#d5ff62] text-base font-black italic text-[#171321]">C</span>
                </button>
                <span class="sidebar-mobile-role rounded-full border border-white/15 px-2 py-1 text-[10px] font-semibold uppercase tracking-widest text-[#b6adc4] md:hidden">{{ auth()->user()->roleLabel() }}</span>
            </div>

            <div class="sidebar-section-heading hidden px-4 pb-5 md:block">
                <div class="h-px bg-white/10"></div>
                <p class="pt-5 text-[10px] font-semibold uppercase tracking-[0.16em] text-[#b6adc4]">Workspace</p>
            </div>

            <nav id="operator-navigation" class="sidebar-nav flex gap-1 overflow-x-auto px-2 pb-5 md:flex-col md:gap-1 md:overflow-visible md:pb-0" aria-label="Glavna navigacija">
                @foreach ($sections as $key => $item)
                    @continue($key === 'profile')
                    <a href="{{ isset($item['route']) ? route($item['route']) : route('operator.workspace', ['section' => $key]) }}" title="{{ $item['title'] }}" @if($section === $key) aria-current="page" @endif class="sidebar-nav-link group flex shrink-0 items-center gap-2 rounded-xl px-2 py-2.5 text-[15.5px] font-medium transition md:w-full {{ $section === $key ? 'bg-[#d5ff62] text-[#171321] shadow-[0_0_18px_rgba(213,255,98,0.17)]' : 'text-[#d0cadb] hover:bg-white/8 hover:text-white' }}">
                        <span class="flex h-[31px] w-[31px] shrink-0 items-center justify-center rounded-lg {{ $section === $key ? 'bg-black/10' : 'bg-white/8 group-hover:bg-white/12' }}" aria-hidden="true">
                            @switch($key)
                                @case('live-monitoring') <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><path d="M3 12h3l2-4 4 8 2-4h7"/><circle cx="19" cy="12" r="2"/></svg> @break
                                @case('live-monitoring-center') <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M7 12h3l2-3 2 6 2-3h2"/></svg> @break
                                @case('events') <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18"/></svg> @break
                                @case('clipers-combo') <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="8" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/><rect x="13" y="13" width="8" height="8" rx="1"/></svg> @break
                                @case('storage-box') <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><rect x="3" y="5" width="18" height="15" rx="2"/><path d="M3 9h18M9 13h6"/></svg> @break
                                @case('streams') <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m10 9 5 3-5 3V9Z"/></svg> @break
                                @case('profile') <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg> @break
                                @case('settings') <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><circle cx="12" cy="12" r="3"/><path d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg> @break
                                @case('admin-event-create') <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18M12 13v5m-2.5-2.5h5"/></svg> @break
                                @case('admin-live-monitoring') <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M8 12h8M12 8v8"/></svg> @break
                                @case('administration') <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M17 8h4M19 6v4M17 16h4"/></svg> @break
                            @endswitch
                        </span>
                        <span class="sidebar-label truncate {{ $key === 'live-monitoring-center' ? 'text-[12px]' : '' }}">{{ $item['title'] }}</span>
                    </a>
                @endforeach
                @if (auth()->user()->email === 'n_stankovic@cliperquick.com')
                    <a href="{{ route('operator.srt-monitor.index') }}" title="SRT nadzor" @if($section === 'srt-monitor') aria-current="page" @endif class="sidebar-nav-link group flex shrink-0 items-center gap-2 rounded-xl px-2 py-2.5 text-[15.5px] font-medium transition md:w-full {{ $section === 'srt-monitor' ? 'bg-[#d5ff62] text-[#171321] shadow-[0_0_18px_rgba(213,255,98,0.17)]' : 'text-[#d0cadb] hover:bg-white/8 hover:text-white' }}">
                        <span class="flex h-[31px] w-[31px] shrink-0 items-center justify-center rounded-lg {{ $section === 'srt-monitor' ? 'bg-black/10' : 'bg-white/8 group-hover:bg-white/12' }}" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-[21px] w-[21px]"><path d="M4 17a8 8 0 0 1 16 0M7 17a5 5 0 0 1 10 0M10 17a2 2 0 0 1 4 0M12 4v6"/><circle cx="12" cy="18" r="1" fill="currentColor" stroke="none"/></svg>
                        </span>
                        <span class="sidebar-label truncate">SRT nadzor</span>
                    </a>
                @endif
            </nav>

            <div class="hidden flex-1 md:block"></div>
            <div class="sidebar-footer hidden border-t border-white/10 px-2 py-5 md:block">
                <div id="sidebar-profile-wrap" class="relative">
                    <button id="sidebar-profile-toggle" type="button" aria-expanded="false" aria-controls="sidebar-profile-menu" aria-label="Meni profila" class="sidebar-user flex w-full items-center gap-2 rounded-xl px-2 py-2 text-left transition hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c8ff45]">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#6c55e9] text-xs font-bold">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                        <span class="sidebar-label min-w-0 flex-1"><span class="block truncate text-xs font-semibold">{{ auth()->user()->name }}</span><span class="block text-[11px] text-[#a99abb]">{{ auth()->user()->roleLabel() }}</span></span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="sidebar-label h-4 w-4 shrink-0 text-[#a99abb]" aria-hidden="true"><path d="m6 15 6-6 6 6"/></svg>
                    </button>
                    <div id="sidebar-profile-menu" class="sidebar-profile-menu absolute bottom-full left-0 z-50 mb-2 hidden w-full min-w-44 rounded-xl border border-white/15 bg-[#21182f] p-1.5 text-sm shadow-[0_16px_40px_rgba(0,0,0,0.55)]" aria-label="Opcije naloga">
                        {{-- Linkovi su privremeno sakriveni zajedno sa glavnim stavkama menija.
                        <a href="{{ route('operator.workspace', ['section' => 'profile']) }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-[#e6deef] hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Profil</a>
                        @if (isset($sections['settings']))
                            <a href="{{ route('operator.workspace', ['section' => 'settings']) }}" class="flex items-center gap-2 rounded-lg px-3 py-2 text-[#e6deef] hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Settings</a>
                        @endif
                        --}}
                        <form method="POST" action="{{ route('logout') }}">@csrf
                            <button type="submit" class="w-full rounded-lg px-3 py-2 text-left text-[#e6deef] hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Log Out</button>
                        </form>
                    </div>
                </div>
            </div>
        </aside>

        <div class="min-w-0">
            <main id="content" class="w-full @yield('content-class') {{ $neonSection ? 'p-4 sm:p-5 lg:px-4 lg:py-6' : 'p-6 sm:p-8 lg:p-10' }}">
                @yield('content')

                <form method="POST" action="{{ route('logout') }}" class="mt-8 md:hidden">@csrf<button type="submit" class="rounded-xl px-5 py-3 text-sm font-semibold {{ $neonSection ? 'border border-white/20 bg-[#171120] text-white' : 'border border-slate-200 bg-white text-slate-700' }}">Log Out</button></form>
            </main>
        </div>
    </div>
</body>
</html>
