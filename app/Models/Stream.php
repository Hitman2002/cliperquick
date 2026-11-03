<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'name', 'protocol', 'url'])]
class Stream extends Model
{
    public function srtPath(): ?string
    {
        if ($this->protocol !== 'srt') {
            return null;
        }

        parse_str((string) parse_url($this->url, PHP_URL_QUERY), $query);
        $streamId = $query['streamid'] ?? null;

        if (! is_string($streamId) || ! preg_match('/^(?:publish|read):([A-Za-z0-9_-][A-Za-z0-9._-]*)(?::|$)/i', $streamId, $matches)) {
            return null;
        }

        return $matches[1];
    }

    public function localHlsPreviewUrl(string $path): string
    {
        return rtrim((string) config('services.streamcut.preview_base_url'), '/').'/'.rawurlencode($path).'/index.m3u8';
    }
}
