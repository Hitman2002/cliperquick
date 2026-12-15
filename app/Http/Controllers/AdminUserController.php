<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminUserController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:8'],
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')],
            'role' => ['required', Rule::in(['admin', 'operator', 'live_manager', 'stream_operator'])],
            'permission_starts_at' => ['nullable', 'date'],
            'permission_ends_at' => ['nullable', 'date'],
        ]);

        [$startsAt, $endsAt] = $this->accessPeriod($data);

        DB::transaction(function () use ($data, $startsAt, $endsAt): void {
            $company = Company::query()->lockForUpdate()->findOrFail($data['company_id']);
            $this->ensureCompanyHasSpace($company);

            User::query()->create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'] ?? null,
                'name' => trim($data['first_name'].' '.($data['last_name'] ?? '')),
                'email' => $data['email'],
                'password' => $data['password'],
                'company_id' => $company->id,
                'role' => $data['role'],
                'permission_starts_at' => $startsAt,
                'permission_ends_at' => $endsAt,
            ]);
        });

        return redirect()->route('admin.administration.index')
            ->with('status', 'Nalog je kreiran.');
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'company_id' => ['required', 'integer', Rule::exists('companies', 'id')],
            'role' => ['required', Rule::in(['admin', 'operator', 'live_manager', 'stream_operator'])],
            'permission_starts_at' => ['nullable', 'date'],
            'permission_ends_at' => ['nullable', 'date'],
        ]);

        [$startsAt, $endsAt] = $this->accessPeriod($data);

        $user = DB::transaction(function () use ($data, $startsAt, $endsAt): User {
            $company = Company::query()->lockForUpdate()->findOrFail($data['company_id']);
            $this->ensureCompanyHasSpace($company);

            return User::query()->create([
                'name' => $data['email'],
                'email' => $data['email'],
                'password' => Str::random(64),
                'company_id' => $company->id,
                'role' => $data['role'],
                'permission_starts_at' => $startsAt,
                'permission_ends_at' => $endsAt,
                'invitation_pending' => true,
            ]);
        });

        try {
            $status = Password::sendResetLink(['email' => $user->email]);
        } catch (Throwable $exception) {
            $user->forceDelete();
            report($exception);

            throw ValidationException::withMessages([
                'email' => 'Pozivnica nije poslata. Proverite podešavanja emaila i pokušajte ponovo.',
            ]);
        }

        if ($status !== Password::ResetLinkSent) {
            $user->forceDelete();

            throw ValidationException::withMessages([
                'email' => 'Pozivnica nije poslata. Pokušajte ponovo.',
            ]);
        }

        $message = config('mail.default') === 'log'
            ? 'Pozivnica za '.$user->email.' je zabeležena u lokalnom logu.'
            : 'Pozivnica je poslata na '.$user->email.'.';

        return redirect()->route('admin.administration.index')->with('status', $message);
    }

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

        [$startsAt, $endsAt] = $this->accessPeriod($data);

        if ($user->is($request->user()) && $data['role'] !== 'admin') {
            throw ValidationException::withMessages([
                'role' => 'Ne možete ukloniti administratorsku ulogu svom nalogu.',
            ]);
        }

        DB::transaction(function () use ($user, $data, $startsAt, $endsAt): void {
            $company = Company::query()->lockForUpdate()->findOrFail($data['company_id']);

            if ($user->company_id !== $company->id && $company->users()->count() >= $company->max_users) {
                $this->ensureCompanyHasSpace($company);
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
                $attributes['invitation_pending'] = false;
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

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable}
     */
    private function accessPeriod(array $data): array
    {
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

        return [$startsAt, $endsAt];
    }

    private function ensureCompanyHasSpace(Company $company): void
    {
        if ($company->users()->count() >= $company->max_users) {
            throw ValidationException::withMessages([
                'company_id' => 'Izabrana kompanija je dostigla maksimalan broj naloga.',
            ]);
        }
    }
}
