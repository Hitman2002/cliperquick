<!doctype html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('cliperquick-favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-950 font-sans text-slate-100">
    <main class="mx-auto flex min-h-screen max-w-5xl flex-col justify-center px-6 py-16">
        <div class="mb-8 inline-flex w-fit items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-400/10 px-4 py-2 text-sm font-medium text-emerald-300">
            <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
            Projekat je spreman
        </div>
        <h1 class="max-w-3xl text-5xl font-bold tracking-tight sm:text-7xl">Dobro došli u {{ config('app.name') }}.</h1>
        <p class="mt-6 max-w-2xl text-lg leading-8 text-slate-300">Početni Laravel projekat sa Vite frontendom i SQLite bazom podataka. Ovde možete da započnete razvoj svoje aplikacije.</p>
        <div class="mt-12 grid gap-4 sm:grid-cols-3">
            <div class="rounded-2xl border border-white/10 bg-white/5 p-6"><div class="text-2xl font-semibold">Laravel</div><p class="mt-2 text-sm leading-6 text-slate-400">Backend, rute i migracije.</p></div>
            <div class="rounded-2xl border border-white/10 bg-white/5 p-6"><div class="text-2xl font-semibold">Vite</div><p class="mt-2 text-sm leading-6 text-slate-400">Brz razvoj i build frontend fajlova.</p></div>
            <div class="rounded-2xl border border-white/10 bg-white/5 p-6"><div class="text-2xl font-semibold">SQLite</div><p class="mt-2 text-sm leading-6 text-slate-400">SQL baza spremna za rad.</p></div>
        </div>
    </main>
</body>
</html>
