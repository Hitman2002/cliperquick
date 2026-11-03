@extends('auth.recovery-layout')

@section('title', 'Zaboravljena lozinka')
@section('heading', 'Zaboravili ste lozinku?')
@section('description', 'Unesite email adresu naloga i poslaćemo vam link za promenu lozinke.')

@section('form')
    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-5">
        @csrf
        <div>
            <label for="email" class="mb-2 block text-sm font-semibold">Email adresa</label>
            <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" required autofocus placeholder="ime@primer.com" class="h-12 w-full rounded-xl border border-white/20 bg-white/[.045] px-4 text-sm text-white outline-none placeholder:text-[#a9a2b6] focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/20">
            @error('email') <p class="mt-2 text-sm text-[#ff929b]">{{ $message }}</p> @enderror
        </div>
        <button type="submit" class="h-12 rounded-xl bg-[#c8ff45] px-5 font-bold text-[#13100f] transition hover:bg-[#d7ff75] focus-visible:outline-2 focus-visible:outline-offset-3 focus-visible:outline-[#c8ff45]">Pošalji link</button>
    </form>
@endsection
