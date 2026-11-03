<!doctype html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kontrolna tabla · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('cliperquick-favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f7f8fb] font-sans text-slate-900">
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-6xl items-center justify-between px-6 py-5">
            <a href="{{ route('dashboard') }}" class="text-xl font-bold text-[#315fae]">CliperQuick.</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium hover:bg-slate-50">Odjavi se</button></form>
        </div>
    </header>
    <main class="mx-auto max-w-6xl px-6 py-16">
        <span class="rounded-full bg-[#e8efff] px-4 py-2 text-xs font-semibold uppercase tracking-wider text-[#315fae]">{{ auth()->user()->role === 'admin' ? 'Administrator' : 'Operator' }}</span>
        <h1 class="mt-7 text-4xl font-bold tracking-tight">Zdravo, {{ auth()->user()->name }}!</h1>
        <p class="mt-4 max-w-xl text-slate-600">Uspešno ste se prijavili na svoj nalog. Ovo je početna kontrolna tabla.</p>
        @if(auth()->user()->role === 'admin')
            <a href="{{ route('admin') }}" class="mt-8 inline-flex rounded-xl bg-[#315fae] px-5 py-3 font-semibold text-white hover:bg-[#264e97]">Admin deo →</a>
        @endif
    </main>
</body>
</html>
