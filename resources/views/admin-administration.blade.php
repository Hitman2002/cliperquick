@extends('layouts.operator')

@section('content')
    <section class="w-full rounded-2xl border border-[#4d3d63] bg-[#120d1c]/95 p-5 text-white shadow-[0_18px_48px_rgba(0,0,0,0.35)] sm:p-6" aria-labelledby="administration-heading">
        <div class="mb-6 flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
            <div>
                <h1 id="administration-heading" class="text-2xl font-bold">Administration</h1>
                <p class="mt-2 text-sm text-[#bcb4ca]">Svi nalozi i status prijave. Aktivan znači da nalog ima sesiju korišćenu u poslednjih {{ config('session.lifetime') }} minuta.</p>
            </div>

            <div class="flex flex-wrap gap-3 lg:shrink-0 lg:justify-end" aria-label="Administration opcije">
                <a href="{{ route('admin.administration.export') }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-[#c8ff45]/40 bg-[#c8ff45]/10 px-4 text-sm font-semibold text-[#d5ff62] transition hover:bg-[#c8ff45]/20 focus-visible:outline-2 focus-visible:outline-[#c8ff45]">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-4" aria-hidden="true"><path d="M12 3v12m0 0 4-4m-4 4-4-4M4 17v3h16v-3"/></svg>
                    Export to PDF
                </a>
                <button type="button" data-open-modal="admin-new-company-modal" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-[#5a466e] bg-[#241a31] px-4 text-sm font-semibold text-[#e6deef] shadow-[0_4px_14px_rgba(0,0,0,0.2)] transition hover:border-[#c8ff45] hover:text-[#d5ff62] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c8ff45]">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-4" aria-hidden="true"><path d="M4 21V7l8-4 8 4v14M2 21h20M8 9h2m4 0h2M8 13h2m4 0h2M9 21v-4h6v4"/></svg>
                    New company
                </button>
                <button type="button" data-open-modal="admin-new-user-modal" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#d5ff62] px-5 text-sm font-bold text-[#171321] shadow-[0_6px_22px_rgba(213,255,98,0.16)] transition hover:bg-[#e2ff91] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#d5ff62]">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-4" aria-hidden="true"><path d="M12 4v16M4 12h16"/></svg>
                    New user
                </button>
            </div>
        </div>

        @if ($errors->has('delete'))
            <p role="alert" class="mb-5 rounded-xl border border-rose-400/40 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">{{ $errors->first('delete') }}</p>
        @endif

        <div class="overflow-x-auto rounded-xl border border-[#4d3d63]">
            <table class="w-full min-w-[760px] text-left text-sm">
                <thead class="bg-[#241a31] text-xs uppercase tracking-wide text-[#bcb4ca]">
                    <tr>
                        <th scope="col" class="px-4 py-3">Nalog</th>
                        <th scope="col" class="px-4 py-3">Email</th>
                        <th scope="col" class="px-4 py-3">Uloga</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                        <th scope="col" class="px-4 py-3 text-right">Radnje</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#4d3d63]">
                    @forelse ($users as $user)
                        @php($isActive = $user->canAccessNow() && in_array($user->id, $activeUserIds))
                        <tr>
                            <th scope="row" class="px-4 py-3 font-semibold">{{ $user->name }}</th>
                            <td class="px-4 py-3 text-[#d6cde0]">{{ $user->email }}</td>
                            <td class="px-4 py-3 text-[#d6cde0]">{{ $user->roleLabel() }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $isActive ? 'bg-[#c8ff45]/15 text-[#d5ff62]' : 'bg-white/10 text-[#bcb4ca]' }}">{{ $user->invitation_pending ? 'Pozvan' : ($isActive ? 'Aktivan' : 'Neaktivan') }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-2">
                                    <button type="button" data-open-modal="edit-user-{{ $user->id }}-modal" aria-label="Uredi nalog {{ $user->email }}" class="flex size-9 items-center justify-center rounded-lg border border-[#5a466e] bg-[#241a31] text-[#d5ff62] transition hover:border-[#c8ff45] hover:bg-[#2a1d3b] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-4" aria-hidden="true"><path d="m15 5 4 4M4 20l4.5-1 11-11a2.12 2.12 0 0 0-3-3l-11 11L4 20Z"/></svg>
                                    </button>
                                    <button type="button" data-open-modal="delete-user-{{ $user->id }}-modal" aria-label="Obriši nalog {{ $user->email }}" @disabled($user->is(auth()->user())) title="{{ $user->is(auth()->user()) ? 'Ne možete obrisati sopstveni nalog' : 'Obriši nalog' }}" class="flex size-9 items-center justify-center rounded-lg border border-rose-400/30 bg-rose-400/10 text-rose-300 transition hover:border-rose-300 hover:bg-rose-400/20 focus-visible:outline-2 focus-visible:outline-rose-300 disabled:cursor-not-allowed disabled:opacity-40">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-4" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3m-9 0 1 13h10l1-13M10 11v6m4-6v6"/></svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-[#bcb4ca]">Nema naloga.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @foreach ($users as $user)
        @php($isEditing = (int) old('_edit_user_id') === $user->id && $errors->any())
        <dialog id="edit-user-{{ $user->id }}-modal" @if($isEditing) data-auto-open @endif aria-labelledby="edit-user-{{ $user->id }}-heading" class="m-auto max-h-[92vh] w-[min(94vw,920px)] max-w-none overflow-y-auto rounded-2xl border border-[#5a466e] bg-[#120d1c] p-0 text-white shadow-[0_28px_90px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/80">
            <div class="flex items-start justify-between gap-4 border-b border-[#4d3d63] px-5 py-5 sm:px-7">
                <div>
                    <h2 id="edit-user-{{ $user->id }}-heading" class="text-xl font-bold">Edit user</h2>
                    <p class="mt-1 text-sm text-[#bcb4ca]">{{ $user->email }}</p>
                </div>
                <button type="button" data-close-modal aria-label="Zatvori" class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-[#5a466e] bg-[#241a31] text-[#e6deef] transition hover:border-[#c8ff45] hover:text-[#d5ff62] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">×</button>
            </div>

            <form method="POST" action="{{ route('admin.users.update', $user) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="_edit_user_id" value="{{ $user->id }}">
                <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-7">
                    @if ($isEditing)
                        <p role="alert" class="rounded-xl border border-rose-400/40 bg-rose-400/10 px-4 py-3 text-sm text-rose-200 sm:col-span-2">Izmene nisu sačuvane: {{ $errors->first() }}</p>
                    @endif
                    <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Name
                        <input name="first_name" type="text" required maxlength="255" autocomplete="given-name" value="{{ $isEditing ? old('first_name') : ($user->first_name ?: $user->name) }}" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                    </label>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Lastname
                        <input name="last_name" type="text" maxlength="255" autocomplete="family-name" value="{{ $isEditing ? old('last_name') : $user->last_name }}" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                    </label>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Email
                        <input name="email" type="email" required autocomplete="email" value="{{ $isEditing ? old('email') : $user->email }}" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                    </label>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Password <span class="normal-case font-normal tracking-normal">(ostavite prazno za postojeću)</span>
                        <input name="password" type="password" minlength="8" autocomplete="new-password" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                    </label>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Company
                        <select name="company_id" required class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                            @foreach ($companies as $company)
                                <option value="{{ $company->id }}" @selected((int) ($isEditing ? old('company_id') : $user->company_id) === $company->id)>{{ $company->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Role
                        <select name="role" required class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                            @foreach (['admin' => 'Administrator', 'operator' => 'Operator', 'live_manager' => 'Live Manager', 'stream_operator' => 'Operator prenosa'] as $role => $label)
                                <option value="{{ $role }}" @selected(($isEditing ? old('role') : $user->role) === $role)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Permission start <span class="normal-case font-normal tracking-normal">(Beograd)</span>
                        <input name="permission_starts_at" type="datetime-local" value="{{ $isEditing ? old('permission_starts_at') : $user->permission_starts_at?->timezone('Europe/Belgrade')->format('Y-m-d\TH:i') }}" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white scheme-dark outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                    </label>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Permission end <span class="normal-case font-normal tracking-normal">(Beograd)</span>
                        <input name="permission_ends_at" type="datetime-local" value="{{ $isEditing ? old('permission_ends_at') : $user->permission_ends_at?->timezone('Europe/Belgrade')->format('Y-m-d\TH:i') }}" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white scheme-dark outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                    </label>
                </div>
                <div class="flex justify-end gap-3 border-t border-[#4d3d63] px-5 py-4 sm:px-7">
                    <button type="button" data-close-modal class="min-h-11 rounded-xl border border-[#5a466e] bg-[#241a31] px-4 text-sm font-semibold text-[#e6deef]">Cancel</button>
                    <button type="submit" class="min-h-11 rounded-xl bg-[#d5ff62] px-5 text-sm font-bold text-[#171321] transition hover:bg-[#e2ff91] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Save changes</button>
                </div>
            </form>
        </dialog>

        <dialog id="delete-user-{{ $user->id }}-modal" aria-labelledby="delete-user-{{ $user->id }}-heading" class="m-auto w-[min(94vw,480px)] max-w-none rounded-2xl border border-rose-400/40 bg-[#120d1c] p-0 text-white shadow-[0_28px_90px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/80">
            <div class="border-b border-[#4d3d63] px-5 py-5">
                <h2 id="delete-user-{{ $user->id }}-heading" class="text-xl font-bold">Obriši nalog?</h2>
                <p class="mt-2 text-sm leading-6 text-[#bcb4ca]">Nalog <strong class="break-all text-white">{{ $user->email }}</strong> više neće moći da se prijavi. Povezani podaci će ostati sačuvani.</p>
            </div>
            <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="flex justify-end gap-3 px-5 py-4">
                @csrf
                @method('DELETE')
                <button type="button" data-close-modal class="min-h-11 rounded-xl border border-[#5a466e] bg-[#241a31] px-4 text-sm font-semibold text-[#e6deef]">Cancel</button>
                <button type="submit" class="min-h-11 rounded-xl bg-rose-500 px-4 text-sm font-bold text-white transition hover:bg-rose-400 focus-visible:outline-2 focus-visible:outline-rose-300">Obriši nalog</button>
            </form>
        </dialog>
    @endforeach

    <dialog id="admin-new-user-modal" aria-labelledby="admin-new-user-heading" aria-describedby="admin-new-user-description" class="m-auto max-h-[92vh] w-[min(94vw,920px)] max-w-none overflow-y-auto rounded-2xl border border-[#5a466e] bg-[#120d1c] p-0 text-white shadow-[0_28px_90px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/80">
        <div class="flex items-start justify-between gap-4 border-b border-[#4d3d63] px-5 py-5 sm:px-7">
            <div>
                <h2 id="admin-new-user-heading" class="text-xl font-bold">New user</h2>
                <p id="admin-new-user-description" class="mt-1 text-sm text-[#bcb4ca]">Izaberite način kreiranja novog naloga i dodele pristupa.</p>
            </div>
            <button type="button" data-close-modal aria-label="Zatvori" class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-[#5a466e] bg-[#241a31] text-[#e6deef] transition hover:border-[#c8ff45] hover:text-[#d5ff62] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5" aria-hidden="true"><path d="M5 5l14 14M19 5 5 19"/></svg>
            </button>
        </div>

        <div class="grid gap-4 p-5 sm:grid-cols-2 sm:p-7">
            <button type="button" data-open-modal="admin-send-invite-modal" class="flex min-h-40 flex-col items-start rounded-2xl border border-[#5a466e] bg-[#21172d] p-5 text-left transition hover:border-[#c8ff45] hover:bg-[#2a1d3b] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c8ff45]">
                <span class="flex size-10 items-center justify-center rounded-xl bg-[#0b0613] text-[#d5ff62]" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/></svg>
                </span>
                <span class="mt-5 text-base font-bold text-white">Send invite</span>
                <span class="mt-2 text-sm leading-5 text-[#bcb4ca]">Pošaljite pozivnicu i dozvolite korisniku da sam izabere lozinku.</span>
            </button>
            <button type="button" data-open-modal="admin-create-user-modal" class="flex min-h-40 flex-col items-start rounded-2xl border border-[#5a466e] bg-[#21172d] p-5 text-left transition hover:border-[#c8ff45] hover:bg-[#2a1d3b] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#c8ff45]">
                <span class="flex size-10 items-center justify-center rounded-xl bg-[#0b0613] text-[#d5ff62]" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5"><path d="M12 4v16M4 12h16"/></svg>
                </span>
                <span class="mt-5 text-base font-bold text-white">Create now</span>
                <span class="mt-2 text-sm leading-5 text-[#bcb4ca]">Kreirajte nalog odmah i dodelite mu pristup.</span>
            </button>
        </div>
    </dialog>

    <dialog id="admin-new-company-modal" @if(old('_admin_form') === 'company' && $errors->any()) data-auto-open @endif aria-labelledby="admin-new-company-heading" aria-describedby="admin-new-company-description" class="m-auto max-h-[92vh] w-[min(94vw,500px)] max-w-none overflow-y-auto rounded-2xl border border-[#5a466e] bg-[#120d1c] p-0 text-white shadow-[0_28px_90px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/80">
        <div class="flex items-start justify-between gap-4 border-b border-[#4d3d63] px-5 py-5 sm:px-6">
            <div>
                <h2 id="admin-new-company-heading" class="text-xl font-bold">New company</h2>
                <p id="admin-new-company-description" class="mt-1 text-sm text-[#bcb4ca]">Unesite naziv kompanije i maksimalan broj naloga.</p>
            </div>
            <button type="button" data-close-modal aria-label="Zatvori" class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-[#5a466e] bg-[#241a31] text-[#e6deef] transition hover:border-[#c8ff45] hover:text-[#d5ff62] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5" aria-hidden="true"><path d="M5 5l14 14M19 5 5 19"/></svg>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.companies.store') }}">
            @csrf
            <input type="hidden" name="_admin_form" value="company">
        <div class="grid gap-5 px-5 py-6 sm:px-6">
            @if(old('_admin_form') === 'company' && $errors->any())
                <p role="alert" class="rounded-xl border border-rose-400/40 bg-rose-400/10 px-4 py-3 text-sm text-rose-200">{{ $errors->first() }}</p>
            @endif
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Company name
                <input name="name" type="text" required maxlength="255" value="{{ old('_admin_form') === 'company' ? old('name') : '' }}" autocomplete="organization" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
            </label>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Max users
                <input name="max_users" type="number" required min="1" value="{{ old('_admin_form') === 'company' ? old('max_users') : '' }}" inputmode="numeric" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
            </label>
        </div>

        <div class="flex flex-wrap justify-end gap-3 border-t border-[#4d3d63] px-5 py-4 sm:px-6">
            <button type="button" data-close-modal class="min-h-11 rounded-xl border border-[#5a466e] bg-[#241a31] px-4 text-sm font-semibold text-[#e6deef] transition hover:border-[#c8ff45] hover:text-[#d5ff62] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">Cancel</button>
            <button type="submit" class="min-h-11 rounded-xl bg-[#d5ff62] px-5 text-sm font-bold text-[#171321] shadow-[0_6px_22px_rgba(213,255,98,0.16)]">Create company</button>
        </div>
        </form>
    </dialog>

    <dialog id="admin-create-user-modal" @if(old('_admin_form') === 'create' && $errors->any()) data-auto-open @endif aria-labelledby="admin-create-user-heading" aria-describedby="admin-create-user-description" class="m-auto max-h-[92vh] w-[min(94vw,920px)] max-w-none overflow-y-auto rounded-2xl border border-[#5a466e] bg-[#120d1c] p-0 text-white shadow-[0_28px_90px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/80">
        <div class="flex items-start justify-between gap-4 border-b border-[#4d3d63] px-5 py-5 sm:px-7">
            <div>
                <h2 id="admin-create-user-heading" class="text-xl font-bold">New user</h2>
                <p id="admin-create-user-description" class="mt-1 text-sm text-[#bcb4ca]">Unesite podatke za novi nalog, ulogu i vreme pristupa.</p>
            </div>
            <button type="button" data-close-modal aria-label="Zatvori" class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-[#5a466e] bg-[#241a31] text-[#e6deef] transition hover:border-[#c8ff45] hover:text-[#d5ff62] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5" aria-hidden="true"><path d="M5 5l14 14M19 5 5 19"/></svg>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.users.store') }}">
            @csrf
            <input type="hidden" name="_admin_form" value="create">
        <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-7">
            @if(old('_admin_form') === 'create' && $errors->any())
                <p role="alert" class="rounded-xl border border-rose-400/40 bg-rose-400/10 px-4 py-3 text-sm text-rose-200 sm:col-span-2">{{ $errors->first() }}</p>
            @endif
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Name
                <input name="first_name" type="text" required maxlength="255" value="{{ old('_admin_form') === 'create' ? old('first_name') : '' }}" autocomplete="given-name" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
            </label>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Lastname
                <input name="last_name" type="text" maxlength="255" value="{{ old('_admin_form') === 'create' ? old('last_name') : '' }}" autocomplete="family-name" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
            </label>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Email
                <input name="email" type="email" required value="{{ old('_admin_form') === 'create' ? old('email') : '' }}" autocomplete="email" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
            </label>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Password
                <input name="password" type="password" required minlength="8" autocomplete="new-password" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
            </label>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Company
                <select name="company_id" required class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                    <option value="">Izaberite kompaniju</option>
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}" @selected(old('_admin_form') === 'create' && (int) old('company_id') === $company->id)>{{ $company->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Role
                <select name="role" required class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                    @foreach (['operator' => 'Operator', 'live_manager' => 'Live Manager', 'stream_operator' => 'Operator prenosa', 'admin' => 'Administrator'] as $role => $label)
                        <option value="{{ $role }}" @selected((old('_admin_form') === 'create' ? old('role', 'operator') : 'operator') === $role)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Permission start
                <input name="permission_starts_at" type="datetime-local" value="{{ old('_admin_form') === 'create' ? old('permission_starts_at') : '' }}" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white scheme-dark outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
            </label>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Permission end
                <input name="permission_ends_at" type="datetime-local" value="{{ old('_admin_form') === 'create' ? old('permission_ends_at') : '' }}" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white scheme-dark outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
            </label>
        </div>
        <div class="flex justify-end gap-3 border-t border-[#4d3d63] px-5 py-4 sm:px-7">
            <button type="button" data-close-modal class="min-h-11 rounded-xl border border-[#5a466e] bg-[#241a31] px-4 text-sm font-semibold text-[#e6deef]">Cancel</button>
            <button type="submit" class="min-h-11 rounded-xl bg-[#d5ff62] px-5 text-sm font-bold text-[#171321]">Create user</button>
        </div>
        </form>
    </dialog>

    <dialog id="admin-send-invite-modal" @if(old('_admin_form') === 'invite' && $errors->any()) data-auto-open @endif aria-labelledby="admin-send-invite-heading" aria-describedby="admin-send-invite-description" class="m-auto max-h-[92vh] w-[min(94vw,920px)] max-w-none overflow-y-auto rounded-2xl border border-[#5a466e] bg-[#120d1c] p-0 text-white shadow-[0_28px_90px_rgba(0,0,0,0.75)] backdrop:bg-[#05030b]/80">
        <div class="flex items-start justify-between gap-4 border-b border-[#4d3d63] px-5 py-5 sm:px-7">
            <div>
                <h2 id="admin-send-invite-heading" class="text-xl font-bold">New user</h2>
                <p id="admin-send-invite-description" class="mt-1 text-sm text-[#bcb4ca]">Pošaljite pozivnicu i odredite ulogu i vreme pristupa.</p>
            </div>
            <button type="button" data-close-modal aria-label="Zatvori" class="flex size-9 shrink-0 items-center justify-center rounded-lg border border-[#5a466e] bg-[#241a31] text-[#e6deef] transition hover:border-[#c8ff45] hover:text-[#d5ff62] focus-visible:outline-2 focus-visible:outline-[#c8ff45]">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5" aria-hidden="true"><path d="M5 5l14 14M19 5 5 19"/></svg>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.users.invite') }}">
            @csrf
            <input type="hidden" name="_admin_form" value="invite">
        <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-7">
            @if(old('_admin_form') === 'invite' && $errors->any())
                <p role="alert" class="rounded-xl border border-rose-400/40 bg-rose-400/10 px-4 py-3 text-sm text-rose-200 sm:col-span-2">{{ $errors->first() }}</p>
            @endif
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Email
                <input name="email" type="email" required value="{{ old('_admin_form') === 'invite' ? old('email') : '' }}" autocomplete="email" placeholder="ime@primer.com" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none placeholder:text-[#8f829e] focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
            </label>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Company
                <select name="company_id" required class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                    <option value="">Izaberite kompaniju</option>
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}" @selected(old('_admin_form') === 'invite' && (int) old('company_id') === $company->id)>{{ $company->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Role
                <select name="role" required class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
                    @foreach (['operator' => 'Operator', 'live_manager' => 'Live Manager', 'stream_operator' => 'Operator prenosa', 'admin' => 'Administrator'] as $role => $label)
                        <option value="{{ $role }}" @selected((old('_admin_form') === 'invite' ? old('role', 'operator') : 'operator') === $role)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="hidden sm:block"></div>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Permission start
                <input name="permission_starts_at" type="datetime-local" value="{{ old('_admin_form') === 'invite' ? old('permission_starts_at') : '' }}" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white scheme-dark outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
            </label>
            <label class="block text-xs font-semibold uppercase tracking-wide text-[#bcb4ca]">Permission end
                <input name="permission_ends_at" type="datetime-local" value="{{ old('_admin_form') === 'invite' ? old('permission_ends_at') : '' }}" class="mt-2 block h-11 w-full rounded-xl border border-[#5a466e] bg-[#21172d] px-3 text-sm font-normal normal-case tracking-normal text-white scheme-dark outline-none focus:border-[#c8ff45] focus:ring-2 focus:ring-[#c8ff45]/15">
            </label>
        </div>
        <div class="flex justify-end gap-3 border-t border-[#4d3d63] px-5 py-4 sm:px-7">
            <button type="button" data-close-modal class="min-h-11 rounded-xl border border-[#5a466e] bg-[#241a31] px-4 text-sm font-semibold text-[#e6deef]">Cancel</button>
            <button type="submit" class="min-h-11 rounded-xl bg-[#d5ff62] px-5 text-sm font-bold text-[#171321]">Send invite</button>
        </div>
        </form>
    </dialog>
@endsection
