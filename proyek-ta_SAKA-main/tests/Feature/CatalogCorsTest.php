<?php

namespace Tests\Feature;

use Tests\TestCase;

class CatalogCorsTest extends TestCase
{
    public function test_configured_origins_receive_cors_headers_for_preflight(): void
    {
        $origins = [
            'https://hamperslebaran.biz.id',
            'https://souvenirpernikahan.web.id',
            'https://souvenirwisuda.web.id',
            'https://parcellebaran.web.id',
            'https://goodiebag.web.id',
            'https://souvenirlebaran.web.id',
            'https://totebag.my.id',
        ];

        foreach ($origins as $origin) {
            $this->call('OPTIONS', '/api/v1/sites/site-a/products', [], [], [], [
                'HTTP_ORIGIN' => $origin,
                'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
                'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-site-key',
            ])->assertSuccessful()->assertHeader('Access-Control-Allow-Origin', $origin);
        }
    }

    public function test_unlisted_origin_does_not_receive_cors_permission(): void
    {
        $this->call('OPTIONS', '/api/v1/sites/site-a/products', [], [], [], [
            'HTTP_ORIGIN' => 'https://example.org',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-site-key',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
