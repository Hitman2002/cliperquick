<?php

namespace App\Http\Controllers;

use App\Models\Stream;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OperatorStreamController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'protocol' => ['required', Rule::in(['hls', 'rtsp', 'rtmp', 'srt'])],
            'url' => ['required', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                $schemes = [
                    'hls' => ['http', 'https'],
                    'rtsp' => ['rtsp'],
                    'rtmp' => ['rtmp'],
                    'srt' => ['srt'],
                ];
                $protocol = $request->input('protocol');
                $scheme = is_string($value) ? strtolower((string) parse_url($value, PHP_URL_SCHEME)) : '';
                $host = is_string($value) ? parse_url($value, PHP_URL_HOST) : null;

                if (! isset($schemes[$protocol]) || ! in_array($scheme, $schemes[$protocol], true) || ! is_string($host) || $host === '' || preg_match('/\s/', (string) $value)) {
                    $fail('URL ne odgovara izabranom protokolu.');
                }
            }],
        ]);

        Stream::create($data + ['user_id' => $request->user()->id]);

        return redirect()->route('operator.workspace', ['section' => 'streams'])->with('status', 'Stream je dodat.');
    }
}
