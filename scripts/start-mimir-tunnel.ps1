$ErrorActionPreference = 'Stop'

$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$logDirectory = Join-Path $projectRoot 'storage\logs'
$ngrokConfig = Join-Path $env:LOCALAPPDATA 'ngrok\ngrok.yml'

if (-not (Test-Path -LiteralPath $ngrokConfig)) {
    throw "ngrok konfiguracija nije pronađena: $ngrokConfig"
}

$started = @()

try {
    $php = Start-Process -FilePath 'php' -ArgumentList @('artisan', 'serve', '--host=127.0.0.1', '--port=8000') -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $logDirectory 'mimir-php.out.log') -RedirectStandardError (Join-Path $logDirectory 'mimir-php.err.log')
    $started += $php

    $proxy = Start-Process -FilePath 'node' -ArgumentList @('scripts/mimir-tunnel-proxy.mjs') -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $logDirectory 'mimir-proxy.out.log') -RedirectStandardError (Join-Path $logDirectory 'mimir-proxy.err.log')
    $started += $proxy

    Start-Sleep -Seconds 2

    $sample = '{"ID":"ngrok-check","URL":"https://example.com/check.mp4","Segments":[]}'
    $localResponse = Invoke-RestMethod -Uri 'http://127.0.0.1:18081/api/mimir_stream' -Method Post -ContentType 'application/json' -Body $sample -TimeoutSec 10
    if ($localResponse.received -ne $true) {
        throw 'Lokalni API nije potvrdio prijem JSON-a.'
    }

    $ngrok = Start-Process -FilePath 'ngrok' -ArgumentList @('http', '18081', '--config', $ngrokConfig, '--log', 'stdout') -WorkingDirectory $projectRoot -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $logDirectory 'mimir-ngrok.out.log') -RedirectStandardError (Join-Path $logDirectory 'mimir-ngrok.err.log')
    $started += $ngrok

    $publicUrl = $null
    for ($attempt = 0; $attempt -lt 20 -and -not $publicUrl; $attempt++) {
        Start-Sleep -Seconds 1
        try {
            $tunnels = Invoke-RestMethod -Uri 'http://127.0.0.1:4040/api/tunnels' -TimeoutSec 2
            $publicUrl = @($tunnels.tunnels | Where-Object { $_.proto -eq 'https' } | Select-Object -First 1)[0].public_url
        } catch {
            # ngrok lokalni API može da se pojavi nekoliko sekundi posle procesa.
        }
    }

    if (-not $publicUrl) {
        throw 'ngrok nije vratio javnu HTTPS adresu.'
    }

    $state = [ordered]@{
        url = "$publicUrl/api/mimir_stream"
        php_pid = $php.Id
        proxy_pid = $proxy.Id
        ngrok_pid = $ngrok.Id
    }
    $state | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $projectRoot 'storage\app\mimir-tunnel.json')
    Write-Output $state.url
} catch {
    foreach ($process in $started) {
        if (-not $process.HasExited) {
            Stop-Process -Id $process.Id -ErrorAction SilentlyContinue
        }
    }
    throw
}
