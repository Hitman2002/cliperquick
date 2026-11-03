<!doctype html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('cliperquick-favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen items-center justify-center bg-[#0b0515] px-6 py-12 font-sans text-white antialiased">
    <main class="w-full max-w-[430px]">
        <div class="mx-auto mb-7 h-14 w-60 overflow-hidden">
            <img src="{{ asset('cliperquick-logo-transparent.png') }}" alt="CliperQuick" class="h-full w-full object-cover object-center">
        </div>
        <h1 class="text-center text-3xl font-black italic tracking-tight">@yield('heading')</h1>
        <p class="mt-3 text-center text-sm leading-6 text-[#bbb5c7]">@yield('description')</p>
        @if (session('status'))
            <p role="status" class="mt-6 rounded-xl border border-[#c8ff45]/30 bg-[#c8ff45]/10 px-4 py-3 text-sm text-[#e2ffad]">{{ session('status') }}</p>
        @endif
        <div class="mt-8">@yield('form')</div>
        <a href="{{ route('login') }}" class="mt-7 block text-center text-sm text-[#d3cedb] underline-offset-4 hover:text-[#c8ff45] hover:underline">Nazad na prijavu</a>
    </main>
</body>
</html>
