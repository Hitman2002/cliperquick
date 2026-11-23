<?php

namespace App\Http\Controllers;

use App\Services\SportsDataClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SportsDataSearchController extends Controller
{
    public function __invoke(Request $request, SportsDataClient $sportsData): JsonResponse
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:80'],
            'type' => ['required', Rule::in(['competition', 'club'])],
        ]);

        $results = collect($sportsData->search(trim($data['q'])))
            ->filter(fn ($result) => is_array($result)
                && ($result['type'] ?? null) === $data['type']
                && is_numeric($result['id'] ?? null))
            ->take(8)
            ->map(function (array $result) use ($data, $sportsData): ?array {
                $name = $data['type'] === 'club'
                    ? ($sportsData->club((int) $result['id'])['name'] ?? null)
                    : ($result['display_name'] ?? null);

                if (! is_string($name) || blank(trim($name))) {
                    return null;
                }

                return [
                    'id' => (int) $result['id'],
                    'name' => trim($name),
                    'context' => is_string($result['context']['name'] ?? null) ? $result['context']['name'] : null,
                ];
            })
            ->filter()
            ->values();

        return response()->json(['results' => $results]);
    }
}
