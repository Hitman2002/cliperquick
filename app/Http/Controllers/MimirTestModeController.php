<?php

namespace App\Http\Controllers;

use App\Services\MimirTestMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MimirTestModeController extends Controller
{
    public function update(Request $request, MimirTestMode $mode): RedirectResponse
    {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = (bool) $validated['enabled'];
        if ($enabled && blank(config('services.mimir.processed_url'))) {
            throw ValidationException::withMessages(['enabled' => 'Prvo podesite adresu API-ja za slanje Mimir događaja.']);
        }

        $mode->setEnabled($enabled);

        return redirect()->route('operator.workspace', ['section' => 'settings'])
            ->with('status', $enabled ? 'Mimir test režim je uključen.' : 'Mimir test režim je isključen.');
    }
}
