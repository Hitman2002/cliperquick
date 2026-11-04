$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$php = (Get-Command php.exe -ErrorAction Stop).Source
$logDirectory = Join-Path $projectRoot 'storage/logs'
$pidFile = Join-Path $projectRoot 'storage/app/clip-worker.pid'
New-Item -ItemType Directory -Path $logDirectory -Force | Out-Null
if (Test-Path -LiteralPath $pidFile) {
    $existingPid = 0
    if ([int]::TryParse((Get-Content -LiteralPath $pidFile -Raw).Trim(), [ref]$existingPid)) {
        $existing = Get-Process -Id $existingPid -ErrorAction SilentlyContinue
        if ($existing -and $existing.ProcessName -eq 'php') {
            Write-Host "Obrada klipova već radi (PID $existingPid)."
            return
        }
    }
}

$worker = Start-Process -FilePath $php -ArgumentList @(
    'artisan', 'queue:work', 'clip_processing', '--queue=clips',
    '--sleep=1', '--timeout=1850', '--tries=1'
) -WorkingDirectory $projectRoot -WindowStyle Hidden -RedirectStandardOutput (Join-Path $logDirectory 'clip-worker.log') -RedirectStandardError (Join-Path $logDirectory 'clip-worker-error.log') -PassThru

Set-Content -LiteralPath $pidFile -Value $worker.Id
Write-Host "Obrada klipova je pokrenuta (PID $($worker.Id))."
