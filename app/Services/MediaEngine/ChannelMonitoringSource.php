<?php

namespace App\Services\MediaEngine;

interface ChannelMonitoringSource
{
    /** @return list<array<string, mixed>> */
    public function monitoringChannels(): array;
}
