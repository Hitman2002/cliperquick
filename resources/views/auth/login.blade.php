<!doctype html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Prijava · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('cliperquick-favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#100b19] font-sans text-white antialiased">
    <main class="grid min-h-screen md:grid-cols-[55.5%_44.5%]">
        <section class="relative isolate flex min-h-[340px] flex-col justify-between overflow-hidden bg-[#08060e] px-7 py-8 sm:min-h-[430px] sm:px-12 sm:py-10 md:min-h-screen md:px-7 md:py-8 lg:px-[6%] lg:py-12" aria-label="CliperQuick Tools">
            <img src="{{ asset('login-flag-green.png') }}" alt="" class="absolute inset-0 -z-20 h-full w-full object-cover object-center" aria-hidden="true">
            <div class="absolute inset-0 -z-10 bg-gradient-to-b from-black/30 via-transparent to-[#08060e]/85"></div>
            <div class="mt-auto max-w-2xl">
                <div class="mb-5 h-1.5 w-12 translate-y-2 rounded-full bg-[#c8ff45] sm:mb-7"></div>
                <h1 class="whitespace-nowrap text-[clamp(1.35rem,5.4vw,2.4rem)] font-black italic leading-[1.05] tracking-[-.055em] md:text-[clamp(1.6rem,3.25vw,3.6rem)]">Sve na jednom mestu.</h1>
                <p class="mt-4 text-sm text-[#d3d0dc] sm:text-lg">Prijavite se i nastavite rad u svom CliperQuick prostoru.</p>
            </div>
        </section>
        <section class="relative isolate flex min-h-[560px] items-center justify-center overflow-hidden bg-[#0b0515] px-7 py-14 sm:px-12 md:z-10 md:min-h-screen md:overflow-visible md:pl-[20%] md:pr-[11%] lg:px-10">
            <div class="pointer-events-none absolute inset-y-0 -left-16 hidden w-32 rounded-[50%] bg-[#0b0515] md:block" aria-hidden="true"></div>
            <div class="relative w-full max-w-[430px]">
                <div class="mb-6 flex flex-col items-center gap-4 text-center lg:mb-9">
                    <div class="relative h-12 w-52 overflow-hidden sm:h-14 sm:w-60">
                        <img src="{{ asset('cliperquick-logo-speed-lines.png') }}" alt="CliperQuick" class="h-full w-full object-cover object-center">
                    </div>
                    <div><h2 class="text-4xl font-black italic leading-tight tracking-[-.055em] sm:text-5xl">Prijavite se</h2><p class="mt-2 text-sm text-[#bbb5c7]">Unesite svoje podatke za pristup nalogu.</p></div>
                </div>
                @if (session('status'))
                    <p role="status" class="mb-5 rounded-xl border border-[#c8ff45]/30 bg-[#c8ff45]/10 px-4 py-3 text-sm text-[#e2ffad]">{{ session('status') }}</p>
                @endif
                <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4 lg:gap-6">
                    @csrf
                    <div><label for="email" class="mb-2 block text-sm font-semibold">Email adresa</label><div class="relative"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-[#d1cbdc]" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg><input id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required autofocus placeholder="ime@primer.com" class="h-11 w-full lg:h-[52px] rounded-xl border border-white/20 bg-white/[.045] pl-12 pr-4 text-sm text-white outline-none transition placeholder:text-[#a9a2b6] focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/20" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"></div>@error('email') <p class="mt-2 text-sm text-[#ff929b]">{{ $message }}</p> @enderror</div>
                    <div><label for="password" class="mb-2 block text-sm font-semibold">Lozinka</label><div class="relative"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="pointer-events-none absolute left-4 top-1/2 h-5 w-5 -translate-y-1/2 text-[#d1cbdc]" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg><input id="password" name="password" type="password" autocomplete="current-password" required placeholder="Unesite lozinku" class="h-11 w-full lg:h-[52px] rounded-xl border border-white/20 bg-white/[.045] pl-12 pr-12 text-sm text-white outline-none transition placeholder:text-[#a9a2b6] focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/20" aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"><button type="button" id="toggle-password" class="absolute inset-y-0 right-3 flex w-8 items-center justify-center text-[#cfc9d9] hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c8ff45]" aria-label="Prikaži lozinku" aria-pressed="false"><svg id="password-visible-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5" aria-hidden="true"><path d="M2 12s3.5-5 10-5 10 5 10 5-3.5 5-10 5S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/></svg><svg id="password-hidden-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="hidden h-5 w-5" aria-hidden="true"><path d="M3 3 21 21M10.6 7.1A12 12 0 0 1 12 7c6.5 0 10 5 10 5a15 15 0 0 1-3.1 3.1M6.2 8.2C3.4 9.7 2 12 2 12s3.5 5 10 5c1.3 0 2.5-.2 3.5-.5"/><path d="M10 10a2.8 2.8 0 0 0 4 4"/></svg></button></div>@error('password') <p class="mt-2 text-sm text-[#ff929b]">{{ $message }}</p> @enderror</div>
                    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-sm">
                        <label for="remember" class="inline-flex cursor-pointer items-center gap-2 text-[#d3cedb]"><input id="remember" name="remember" type="checkbox" value="1" {{ old('remember') ? 'checked' : '' }} class="h-4 w-4 rounded border-white/30 bg-white/5 accent-[#c8ff45]">Remember me</label>
                        <a href="{{ route('password.request') }}" class="italic text-[#d3cedb] underline-offset-4 hover:text-[#c8ff45] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c8ff45]">Forgot password?</a>
                    </div>
                    <button type="submit" class="mt-1 flex h-11 w-full lg:h-[54px] items-center justify-center gap-3 rounded-xl bg-[#c8ff45] px-5 font-bold text-[#13100f] transition hover:bg-[#d7ff75] focus-visible:outline-2 focus-visible:outline-offset-3 focus-visible:outline-[#c8ff45]">Prijavite se <span class="text-xl leading-none" aria-hidden="true">→</span></button>
                </form>
                <p class="mt-4 border-t border-white/10 pt-4 text-center text-xs text-[#a9a2b6]">CliperQuick · Siguran pristup vašem prostoru</p>
            </div>
        </section>
    </main>
</body>
</html>
