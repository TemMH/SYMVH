<?php

declare(strict_types=1);

(static function (): void {
    $runId = $_SERVER['HTTP_X_KPAC_PERF'] ?? '';
    $dispatchedAt = $_SERVER['KPAC_DISPATCHED_AT'] ?? null;
    if (!preg_match('/\A[a-zA-Z0-9-]{1,48}\z/', $runId) || !is_numeric($dispatchedAt) || $_SERVER['REQUEST_METHOD'] !== 'GET') {
        return;
    }

    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $scenario = match (true) {
        $path === '/api/catalog/videos' => 'catalog',
        is_string($path) && preg_match('~\A/api/catalog/videos/[1-9][0-9]*/play\z~', $path) === 1 => 'video',
        default => null,
    };
    if ($scenario === null) {
        return;
    }

    $startedAt = $_SERVER['REQUEST_TIME_FLOAT'];
    header_register_callback(static function () use ($runId, $scenario, $dispatchedAt, $startedAt): void {
        $sample = json_encode([
            'runId' => $runId,
            'scenario' => $scenario,
            'beforePhpMs' => round(max(0, $startedAt - (float) $dispatchedAt) * 1000, 2),
            'phpToHeadersMs' => round((microtime(true) - $startedAt) * 1000, 2),
        ], JSON_THROW_ON_ERROR);

        error_log('KPAC_TIMING '.$sample);
    });
})();
