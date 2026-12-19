<?php

namespace Tests\Feature;

use App\Services\SrtDvrStorageBox;
use Tests\TestCase;

class SrtDvrStorageBoxTest extends TestCase
{
    public function test_transfer_percent_uses_bytes_and_waits_for_final_sync_before_showing_one_hundred(): void
    {
        $storageBox = app(SrtDvrStorageBox::class);

        $this->assertSame(0.0, $storageBox->percentFromBytes(0, 1000));
        $this->assertSame(50.0, $storageBox->percentFromBytes(500, 1000));
        $this->assertSame(99.9, $storageBox->percentFromBytes(999, 1000));
        $this->assertSame(99.9, $storageBox->percentFromBytes(1000, 1000));
        $this->assertSame(0.0, $storageBox->percentFromBytes(0, 0));
    }
}
