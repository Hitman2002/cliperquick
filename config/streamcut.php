<?php

$dvrWindowMinutes = max(1, (int) env('STREAMCUT_DVR_WINDOW_MINUTES', 10));

return [
    'dvr_window_minutes' => $dvrWindowMinutes,
    'hls_list_size' => $dvrWindowMinutes * 30,
    'context_before_seconds' => (int) env('STREAMCUT_CONTEXT_BEFORE_SECONDS', 20),
    'context_after_seconds' => (int) env('STREAMCUT_CONTEXT_AFTER_SECONDS', 20),
];
