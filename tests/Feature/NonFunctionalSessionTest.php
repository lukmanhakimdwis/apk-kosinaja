<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\ArraySessionHandler;
use Tests\TestCase;

class NonFunctionalSessionTest extends TestCase
{
    use RefreshDatabase;

    // NF7-01: batas sesi dan kedaluwarsa data setelah 60 menit.
    public function test_nf7_01_session_memiliki_batas_waktu_60_menit(): void
    {
        $this->assertEquals(60, config('session.lifetime'));
        $handler = new ArraySessionHandler((int) config('session.lifetime'));
        $this->freezeTime();
        try {
            $handler->write('session-test', 'data-session');
            $this->travel(59)->minutes();
            $this->assertSame('data-session', $handler->read('session-test'));
            $this->travel(2)->minutes();
            $this->assertSame('', $handler->read('session-test'));
        } finally {
            $this->travelBack();
        }
    }

    // NF7-02: data sesi tetap tersedia sebelum batas waktu.
    public function test_nf7_02_session_dapat_digunakan_sebelum_batas_waktu(): void
    {
        $handler = new ArraySessionHandler((int) config('session.lifetime'));
        $this->freezeTime();
        try {
            $handler->write('session-active', 'data-session');
            $this->travel(30)->minutes();
            $this->assertSame('data-session', $handler->read('session-active'));
            $handler->write('session-active', 'data-session-baru');
            $this->travel(40)->minutes();
            $this->assertSame('data-session-baru', $handler->read('session-active'));
        } finally {
            $this->travelBack();
        }
    }
}
