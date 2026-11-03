param(
    [ValidatePattern('^[A-Za-z0-9_-][A-Za-z0-9._-]*$')]
    [string]$StreamPath = 'ips-liv',

    [ValidateRange(1024, 65535)]
    [int]$LocalRtspPort = 18554,

    [string]$AppUrl = 'http://127.0.0.1:8000'
)

$ErrorActionPreference = 'Stop'
$ssh = (Get-Command ssh.exe -ErrorAction Stop).Source
$ffmpeg = (Get-Command ffmpeg.exe -ErrorAction Stop).Source
$php = (Get-Command php.exe -ErrorAction Stop).Source
$previewConfig = & $php (Join-Path $PSScriptRoot 'artisan') streamcut:preview-config | ConvertFrom-Json
if ($LASTEXITCODE -ne 0 -or -not $previewConfig) {
    throw 'Nije moguce ucitati podesavanja DVR prozora.'
}
$hlsListSize = [string]$previewConfig.hls_list_size
$publicRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot 'public'))
$outputDir = [System.IO.Path]::GetFullPath((Join-Path $publicRoot "live-preview/$StreamPath"))

if (-not $outputDir.StartsWith($publicRoot + [System.IO.Path]::DirectorySeparatorChar, [System.StringComparison]::OrdinalIgnoreCase)) {
    throw 'Neispravna putanja za privremeni HLS stream.'
}

$playlist = Join-Path $outputDir 'index.m3u8'
$segmentPattern = Join-Path $outputDir 'segment_%06d.ts'
$logPath = Join-Path $PSScriptRoot 'storage/logs/watch-hls-ffmpeg.log'
$url = '{0}/live-preview/{1}/index.m3u8' -f $AppUrl.TrimEnd('/'), $StreamPath
$sshProcess = $null
$ffmpegProcess = $null
$queueProcess = $null
$scheduleProcess = $null

try {
    if (Test-Path -LiteralPath $outputDir) {
        Remove-Item -LiteralPath $outputDir -Recurse -Force
    }
    New-Item -ItemType Directory -Path $outputDir -Force | Out-Null

    Write-Host 'SSH ce zatraziti lozinku u ovom prozoru. Ostavite ga otvorenog dok gledate prenos.' -ForegroundColor Cyan
    $forward = '{0}:127.0.0.1:8554' -f $LocalRtspPort
    $sshProcess = Start-Process -FilePath $ssh -ArgumentList @(
        '-o', 'ExitOnForwardFailure=yes',
        '-o', 'ServerAliveInterval=30',
        '-N', '-L', $forward,
        'root@136.243.38.221'
    ) -NoNewWindow -PassThru

    $connected = $false
    for ($attempt = 0; $attempt -lt 90; $attempt++) {
        if ($sshProcess.HasExited) {
            throw 'SSH prozor je zatvoren pre uspostavljanja tunela.'
        }

        try {
            $client = [System.Net.Sockets.TcpClient]::new('127.0.0.1', $LocalRtspPort)
            $client.Dispose()
            $connected = $true
            break
        } catch {
            Start-Sleep -Seconds 1
        }
    }

    if (-not $connected) {
        throw 'SSH tunel nije uspostavljen u roku od 90 sekundi.'
    }

    $rtspUrl = 'rtsp://127.0.0.1:{0}/{1}' -f $LocalRtspPort, $StreamPath
    $ffmpegArgs = @(
        '-hide_banner', '-loglevel', 'warning',
        '-rtsp_transport', 'tcp', '-i', $rtspUrl,
        '-map', '0:v:0', '-map', '0:a?',
        '-c:v', 'copy', '-c:a', 'aac', '-b:a', '128k',
        '-f', 'hls', '-hls_time', '2', '-hls_list_size', $hlsListSize,
        '-hls_start_number_source', 'epoch',
        '-hls_flags', 'delete_segments+program_date_time+append_list+discont_start+omit_endlist',
        '-hls_segment_filename', ('"' + $segmentPattern + '"'),
        ('"' + $playlist + '"')
    )

    $queueProcess = Start-Process -FilePath $php -ArgumentList @(
        'artisan', 'queue:work', 'streamcut_context', '--queue=streamcut-context',
        '--sleep=1', '--timeout=300', '--tries=6'
    ) -WorkingDirectory $PSScriptRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $PSScriptRoot 'storage/logs/streamcut-context.log') -RedirectStandardError (Join-Path $PSScriptRoot 'storage/logs/streamcut-context-error.log') -PassThru

    $scheduleProcess = Start-Process -FilePath $php -ArgumentList @(
        'artisan', 'schedule:work'
    ) -WorkingDirectory $PSScriptRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $PSScriptRoot 'storage/logs/streamcut-schedule.log') -RedirectStandardError (Join-Path $PSScriptRoot 'storage/logs/streamcut-schedule-error.log') -PassThru

    $wasReady = $false
    while (-not $sshProcess.HasExited) {
        $startedAt = [DateTime]::UtcNow
        $ffmpegProcess = Start-Process -FilePath $ffmpeg -ArgumentList $ffmpegArgs -RedirectStandardError $logPath -WindowStyle Hidden -PassThru

        $ready = $false
        for ($attempt = 0; $attempt -lt 60; $attempt++) {
            if ($ffmpegProcess.HasExited -or $sshProcess.HasExited) {
                break
            }
            if ((Test-Path -LiteralPath $playlist) -and (Get-Item -LiteralPath $playlist).LastWriteTimeUtc -ge $startedAt -and ((Get-Content -LiteralPath $playlist -Raw) -match '#EXTINF')) {
                $ready = $true
                break
            }
            Start-Sleep -Seconds 1
        }

        if ($ready) {
            Write-Host $(if ($wasReady) { 'HLS prenos je ponovo povezan:' } else { 'Lokalni HLS URL je spreman:' }) -ForegroundColor Green
            Write-Host $url -ForegroundColor White
            if (-not $wasReady) {
                Write-Host 'Ostavite ovaj prozor ukljucen dok gledate prenos. Za zaustavljanje pritisnite Ctrl+C.'
            }
            $wasReady = $true
            while (-not $sshProcess.HasExited -and -not $ffmpegProcess.HasExited) {
                Start-Sleep -Seconds 2
            }
        } elseif (-not $ffmpegProcess.HasExited) {
            Stop-Process -Id $ffmpegProcess.Id -Force -ErrorAction SilentlyContinue
        }

        if (-not $sshProcess.HasExited) {
            $details = if (Test-Path -LiteralPath $logPath) { (Get-Content -LiteralPath $logPath -Tail 3) -join ' ' } else { '' }
            Write-Warning "RTSP izvor nije dostupan ili je prekinut. Novi pokusaj za 5 s. $details"
            Start-Sleep -Seconds 5
        }
    }
    throw 'SSH tunel je prekinut. Ponovo pokrenite skriptu i prijavite se.'
} finally {
    if ($queueProcess -and -not $queueProcess.HasExited) {
        Stop-Process -Id $queueProcess.Id -Force -ErrorAction SilentlyContinue
    }
    if ($scheduleProcess -and -not $scheduleProcess.HasExited) {
        Stop-Process -Id $scheduleProcess.Id -Force -ErrorAction SilentlyContinue
    }
    if ($ffmpegProcess -and -not $ffmpegProcess.HasExited) {
        Stop-Process -Id $ffmpegProcess.Id -Force -ErrorAction SilentlyContinue
    }
    if ($sshProcess -and -not $sshProcess.HasExited) {
        Stop-Process -Id $sshProcess.Id -Force -ErrorAction SilentlyContinue
    }
    # Keep the last DVR segments if the tunnel drops; a new manual start clears them.
}
