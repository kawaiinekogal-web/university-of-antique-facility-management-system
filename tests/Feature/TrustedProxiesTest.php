<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    public function test_forwarded_ip_from_an_untrusted_source_is_ignored(): void
    {
        Route::get('/_test/client-ip', fn (Request $request) => $request->ip());

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->withHeader('X-Forwarded-For', '203.0.113.20')
            ->get('/_test/client-ip')
            ->assertOk()
            ->assertSeeText('198.51.100.10');
    }

    public function test_forwarded_ip_from_a_configured_loopback_proxy_is_used(): void
    {
        Route::get('/_test/client-ip', fn (Request $request) => $request->ip());

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('X-Forwarded-For', '203.0.113.20')
            ->get('/_test/client-ip')
            ->assertOk()
            ->assertSeeText('203.0.113.20');
    }
}