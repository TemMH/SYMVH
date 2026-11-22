param(
    [ValidateRange(3, 120)]
    [int] $Seconds = 30
)

$ErrorActionPreference = 'Stop'
$timer = [System.Diagnostics.Stopwatch]::StartNew()
$samples = @(
    do {
        $json = docker compose exec -T nginx wget -qO- -T 3 'http://127.0.0.1:8081/fpm-status?json'
        if ($LASTEXITCODE -ne 0) {
            throw 'Cannot read PHP-FPM status. Start the local nginx and php-fpm containers first.'
        }
        $json | ConvertFrom-Json
        if ($timer.Elapsed.TotalSeconds -lt $Seconds) { Start-Sleep -Seconds 1 }
    } while ($timer.Elapsed.TotalSeconds -lt $Seconds)
)

$first = $samples[0]
$last = $samples[-1]
if ($samples.Count -lt 2 -or $first.'start time' -ne $last.'start time') {
    throw 'Need at least two samples from the same PHP-FPM run. Retry with a longer duration.'
}

$active = $samples | Measure-Object -Property 'active processes' -Average -Maximum
$queue = $samples | Measure-Object -Property 'listen queue' -Maximum
[ordered]@{
    samples = $samples.Count
    averageActive = [Math]::Round($active.Average, 2)
    sampledPeakActive = [int] $active.Maximum
    sampledPeakQueue = [int] $queue.Maximum
    acceptedConnections = $last.'accepted conn' - $first.'accepted conn'
    maxChildrenReachedDelta = $last.'max children reached' - $first.'max children reached'
} | ConvertTo-Json
