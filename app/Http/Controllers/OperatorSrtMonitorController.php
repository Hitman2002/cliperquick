<?php

namespace App\Http\Controllers;

use App\Services\SrtDvrManager;
use App\Services\SrtPortMonitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class OperatorSrtMonitorController extends Controller
{
    public function index(SrtPortMonitor $monitor): View
    {
        return view('operator.srt-monitor', [
            'section' => 'srt-monitor',
            'sections' => OperatorWorkspaceController::sections(),
            'current' => ['title' => 'SRT nadzor'],
            'feeds' => $monitor->statuses(),
        ]);
    }

    public function status(SrtPortMonitor $monitor): JsonResponse
    {
        return response()->json(['feeds' => $monitor->statuses()])
            ->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, int $port, SrtPortMonitor $monitor): RedirectResponse
    {
        abort_unless(isset(SrtPortMonitor::FEEDS[$port]), 404);
        $mode = $request->validate(['mode' => ['required', Rule::in(['plain', 'streamid', 'closed'])]])['mode'];

        try {
            $monitor->switchMode($port, $mode);
        } catch (RuntimeException $exception) {
            Log::warning('SRT režim nije promenjen', ['port' => $port, 'reason' => $exception->getMessage()]);

            return back()->withErrors(['mode' => 'Prebacivanje nije uspelo. Proverite stanje servisa.']);
        }

        return redirect()->route('operator.srt-monitor.index')
            ->with('status', match ($mode) {
                'closed' => 'SRT port je zatvoren.',
                'plain' => 'Uključen prijem bez Stream ID-a.',
                'streamid' => 'Uključen prijem sa Stream ID-om.',
            });
    }

    public function rename(Request $request, int $port, SrtDvrManager $dvr): RedirectResponse
    {
        abort_unless(isset(SrtPortMonitor::FEEDS[$port]), 404);
        $name = $request->validate(['name' => ['required', 'string', 'min:3', 'max:120']])['name'];
        $stream = $dvr->streamForPort($port);
        abort_if($stream === null, 404);
        $stream->update(['name' => trim($name)]);

        return redirect()->route('operator.srt-monitor.index')->with('status', 'Naziv porta je ažuriran.');
    }

    public function startArchive(Request $request, int $port, SrtDvrManager $dvr): RedirectResponse
    {
        abort_unless(isset(SrtPortMonitor::FEEDS[$port]), 404);
        $destination = $request->validate(['destination' => ['required', Rule::in(['local', 'storage_box'])]])['destination'];
        try {
            $dvr->start($port, $destination);
        } catch (RuntimeException $exception) {
            Log::warning('SRT DVR nije pokrenut', ['port' => $port, 'reason' => $exception->getMessage()]);

            return back()->withErrors(['dvr' => 'Čuvanje DVR-a nije pokrenuto. Proverite stanje servisa.']);
        }

        return redirect()->route('operator.srt-monitor.index')->with('status', $destination === 'storage_box'
            ? 'Prenos dostupnog DVR-a na Storage Box je pokrenut i nastavlja se dok stižu novi segmenti.'
            : 'Dostupni DVR je sačuvan lokalno. Novi segmenti se čuvaju dok je snimanje uključeno.');
    }

    public function stopArchive(int $port, SrtDvrManager $dvr): RedirectResponse
    {
        abort_unless(isset(SrtPortMonitor::FEEDS[$port]), 404);
        try {
            $dvr->stop($port);
        } catch (RuntimeException $exception) {
            Log::warning('SRT DVR nije zaustavljen', ['port' => $port, 'reason' => $exception->getMessage()]);

            return back()->withErrors(['dvr' => 'Čuvanje DVR-a nije zaustavljeno. Proverite stanje servisa.']);
        }

        return redirect()->route('operator.srt-monitor.index')->with('status', 'Dalje čuvanje je zaustavljeno. Postojeći snimak je sačuvan.');
    }

    public function archive(int $port, string $session, SrtDvrManager $dvr): View
    {
        abort_unless(isset(SrtPortMonitor::FEEDS[$port]), 404);
        abort_if($dvr->archiveFile($port, $session, 'index.m3u8') === null, 404);

        return view('operator.srt-archive', [
            'section' => 'srt-monitor',
            'sections' => OperatorWorkspaceController::sections(),
            'current' => ['title' => 'Sačuvani DVR'],
            'playlistUrl' => route('operator.srt-monitor.archive.playlist', [$port, $session]),
            'port' => $port,
        ]);
    }

    public function archivePlaylist(int $port, string $session, SrtDvrManager $dvr): Response
    {
        $playlist = $dvr->archivePlaylist($port, $session);
        abort_if($playlist === null, 404);
        $lines = explode("\n", $playlist);
        foreach ($lines as &$line) {
            $segment = trim($line);
            if (preg_match('/^segment_(?:seed_)?\d+\.ts$/', $segment)) {
                $line = route('operator.srt-monitor.archive.segment', [$port, $session, $segment]);
            }
        }

        return response(implode("\n", $lines), 200, [
            'Content-Type' => 'application/vnd.apple.mpegurl',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function archiveSegment(int $port, string $session, string $segment, SrtDvrManager $dvr): Response
    {
        $path = $dvr->archiveFile($port, $session, $segment);
        abort_if($path === null, 404);

        return response()->file($path, [
            'Content-Type' => 'video/mp2t',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
