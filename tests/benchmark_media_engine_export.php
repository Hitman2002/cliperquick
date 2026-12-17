<?php

use App\Services\MediaEngine\OriginalDvrClipExporter;
use Illuminate\Contracts\Console\Kernel;

/**
 * Disposable benchmark driver; never called by application routes or jobs.
 * Usage: php tests/benchmark_media_engine_export.php playlist start end fps output
 */

require __DIR__.'/../vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $path = __DIR__.'/../app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($path)) {
            require $path;
        }
    }
}, true, true);

if ($argc !== 6) {
    fwrite(STDERR, "Expected playlist, start, end, fps and output.\n");
    exit(2);
}

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

(new OriginalDvrClipExporter)->export(
    $argv[1],
    (float) $argv[2],
    (float) $argv[3],
    (float) $argv[4],
    $argv[5],
);
