param(
    [ValidateRange(1024, 65535)]
    [int]$LocalRtspPort = 18555,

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
$previewRoot = [System.IO.Path]::GetFullPath((Join-Path $publicRoot 'live-preview'))
$logRoot = Join-Path $PSScriptRoot 'storage/logs'
$processes = @{}
$sshProcess = $null
$queueProcess = $null
$scheduleProcess = $null

try {
    Write-Host 'Prijavite se na SSH u ovom prozoru. SRT streamovi iz aktivnih evenata ce se automatski prikazivati kao HLS.' -ForegroundColor Cyan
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

    $queueProcess = Start-Process -FilePath $php -ArgumentList @(
        'artisan', 'queue:work', 'streamcut_context', '--queue=streamcut-context',
        '--sleep=1', '--timeout=300', '--tries=6'
    ) -WorkingDirectory $PSScriptRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $logRoot 'streamcut-context.log') -RedirectStandardError (Join-Path $logRoot 'streamcut-context-error.log') -PassThru
    $scheduleProcess = Start-Process -FilePath $php -ArgumentList @(
        'artisan', 'schedule:work'
    ) -WorkingDirectory $PSScriptRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $logRoot 'streamcut-schedule.log') -RedirectStandardError (Join-Path $logRoot 'streamcut-schedule-error.log') -PassThru

    Push-Location $PSScriptRoot
    try {
        while (-not $sshProcess.HasExited) {
            $paths = @(& $php artisan streamcut:preview-paths | ConvertFrom-Json)
            if ($LASTEXITCODE -ne 0) {
                throw 'Nije moguce ucitati SRT putanje iz baze.'
            }

            foreach ($path in @($processes.Keys)) {
                if ($path -notin $paths) {
                    if (-not $processes[$path].HasExited) {
                        Stop-Process -Id $processes[$path].Id -Force -ErrorAction SilentlyContinue
                    }
                    $processes.Remove($path)
                }
            }

            foreach ($path in $paths) {
                if ($path -notmatch '^[A-Za-z0-9_-][A-Za-z0-9._-]*$') {
                    continue
                }
                if ($processes.ContainsKey($path) -and -not $processes[$path].HasExited) {
                    continue
                }

                $outputDir = [System.IO.Path]::GetFullPath((Join-Path $previewRoot $path))
                if (-not $outputDir.StartsWith($previewRoot + [System.IO.Path]::DirectorySeparatorChar, [System.StringComparison]::OrdinalIgnoreCase)) {
                    continue
                }
                $playlist = Join-Path $outputDir 'index.m3u8'
                if ((Test-Path -LiteralPath $playlist) -and (Get-Item -LiteralPath $playlist).LastWriteTimeUtc -gt [DateTime]::UtcNow.AddSeconds(-10)) {
                    continue
                }
                if (Test-Path -LiteralPath $outputDir) {
                    Remove-Item -LiteralPath $outputDir -Recurse -Force
                }
                New-Item -ItemType Directory -Path $outputDir -Force | Out-Null

                $rtspUrl = 'rtsp://127.0.0.1:{0}/{1}' -f $LocalRtspPort, $path
                $segmentPattern = Join-Path $outputDir 'segment_%06d.ts'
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
                $logPath = Join-Path $logRoot "watch-hls-$path.log"
                $processes[$path] = Start-Process -FilePath $ffmpeg -ArgumentList $ffmpegArgs -WindowStyle Hidden -RedirectStandardError $logPath -PassThru
                Write-Host ('HLS pregled za {0}: {1}/live-preview/{0}/index.m3u8' -f $path, $AppUrl.TrimEnd('/')) -ForegroundColor Green
            }
            Start-Sleep -Seconds 5
        }
        throw 'SSH tunel je prekinut. Ponovo pokrenite skriptu.'
    } finally {
        Pop-Location
    }
} finally {
    foreach ($process in $processes.Values) {
        if ($process -and -not $process.HasExited) {
            Stop-Process -Id $process.Id -Force -ErrorAction SilentlyContinue
        }
    }
    foreach ($process in @($queueProcess, $scheduleProcess, $sshProcess)) {
        if ($process -and -not $process.HasExited) {
            Stop-Process -Id $process.Id -Force -ErrorAction SilentlyContinue
        }
    }
}
