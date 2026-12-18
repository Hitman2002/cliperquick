<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $remember = $request->boolean('remember');
        unset($credentials['remember']);

        if (! Auth::attempt($credentials, $remember)) {
            return back()->withErrors([
                'email' => 'Email adresa ili lozinka nisu ispravni.',
            ])->onlyInput('email');
        }

        if (! $request->user()->canAccessNow()) {
            Auth::logout();

            return back()->withErrors([
                'email' => 'Pristup ovom nalogu trenutno nije dozvoljen.',
            ])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route(
            $request->user()->isWorkspaceUser() ? 'operator.workspace' : 'dashboard',
            $request->user()->isWorkspaceUser()
                ? ['section' => $request->user()->role === 'live_manager' ? 'live-monitoring' : 'events'] : [],
        );
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
