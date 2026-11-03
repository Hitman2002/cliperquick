@extends('auth.recovery-layout')

@section('title', 'Nova lozinka')
@section('heading', 'Postavite novu lozinku')
@section('description', 'Unesite novu lozinku za svoj CliperQuick nalog.')

@section('form')
    <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-5">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div>
            <label for="email" class="mb-2 block text-sm font-semibold">Email adresa</label>
            <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email', $email) }}" required class="h-12 w-full rounded-xl border border-white/20 bg-white/[.045] px-4 text-sm text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/20">
            @error('email') <p class="mt-2 text-sm text-[#ff929b]">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="password" class="mb-2 block text-sm font-semibold">Nova lozinka</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8" class="h-12 w-full rounded-xl border border-white/20 bg-white/[.045] px-4 text-sm text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/20">
            @error('password') <p class="mt-2 text-sm text-[#ff929b]">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="password_confirmation" class="mb-2 block text-sm font-semibold">Potvrdite lozinku</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="8" class="h-12 w-full rounded-xl border border-white/20 bg-white/[.045] px-4 text-sm text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/20">
        </div>
        <button type="submit" class="h-12 rounded-xl bg-[#c8ff45] px-5 font-bold text-[#13100f] transition hover:bg-[#d7ff75] focus-visible:outline-2 focus-visible:outline-offset-3 focus-visible:outline-[#c8ff45]">Promeni lozinku</button>
    </form>
@endsection
