<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminCompanyController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('companies', 'name')],
            'max_users' => ['required', 'integer', 'min:1'],
        ]);

        Company::query()->create($data);

        return redirect()->route('admin.administration.index')
            ->with('status', 'Kompanija je kreirana.');
    }
}
