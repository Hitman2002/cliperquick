<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'password' => ['nullable', 'string', 'min:8'],
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')],
            'role' => ['required', Rule::in(['admin', 'operator', 'live_manager', 'stream_operator'])],
            'permission_starts_at' => ['nullable', 'date'],
            'permission_ends_at' => ['nullable', 'date'],
        ]);

        $startsAt = filled($data['permission_starts_at'] ?? null)
            ? CarbonImmutable::parse($data['permission_starts_at'], 'Europe/Belgrade')->utc()
            : null;
        $endsAt = filled($data['permission_ends_at'] ?? null)
            ? CarbonImmutable::parse($data['permission_ends_at'], 'Europe/Belgrade')->utc()
            : null;

        if ($startsAt && $endsAt && $endsAt->lessThanOrEqualTo($startsAt)) {
            throw ValidationException::withMessages([
                'permission_ends_at' => 'Kraj pristupa mora biti posle početka.',
            ]);
        }

        if ($user->is($request->user()) && $data['role'] !== 'admin') {
            throw ValidationException::withMessages([
                'role' => 'Ne možete ukloniti administratorsku ulogu svom nalogu.',
            ]);
        }

        DB::transaction(function () use ($user, $data, $startsAt, $endsAt): void {
            $company = Company::query()->lockForUpdate()->findOrFail($data['company_id']);

            if ($user->company_id !== $company->id && $company->users()->count() >= $company->max_users) {
                throw ValidationException::withMessages([
                    'company_id' => 'Izabrana kompanija je dostigla maksimalan broj naloga.',
                ]);
            }

            if ($user->role === 'admin' && $data['role'] !== 'admin' && User::query()->where('role', 'admin')->count() <= 1) {
                throw ValidationException::withMessages([
                    'role' => 'Poslednji administrator ne može izgubiti administratorsku ulogu.',
                ]);
            }

            $attributes = [
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'] ?? null,
                'name' => trim($data['first_name'].' '.($data['last_name'] ?? '')),
                'email' => $data['email'],
                'company_id' => $company->id,
                'role' => $data['role'],
                'permission_starts_at' => $startsAt,
                'permission_ends_at' => $endsAt,
            ];

            if (filled($data['password'] ?? null)) {
                $attributes['password'] = $data['password'];
            }

            $user->update($attributes);
        });

        return redirect()->route('admin.administration.index')
            ->with('status', 'Nalog je sačuvan.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages([
                'delete' => 'Ne možete obrisati sopstveni nalog.',
            ]);
        }

        if ($user->role === 'admin' && User::query()->where('role', 'admin')->count() <= 1) {
            throw ValidationException::withMessages([
                'delete' => 'Poslednji administrator ne može biti obrisan.',
            ]);
        }

        DB::transaction(function () use ($user): void {
            $user->delete();
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        });

        return redirect()->route('admin.administration.index')
            ->with('status', 'Nalog '.$user->email.' je obrisan.');
    }
}
