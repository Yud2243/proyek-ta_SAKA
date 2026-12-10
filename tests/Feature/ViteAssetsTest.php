<?php

namespace Tests\Feature;

use Illuminate\Foundation\Vite;
use Tests\TestCase;

class ViteAssetsTest extends TestCase
{
    public function test_dashboard_uses_built_assets_unless_local_hot_reload_is_enabled(): void
    {
        $marker = tmpfile();
        $this->assertIsResource($marker);
        fwrite($marker, 'http://localhost:5173');

        try {
            $vite = $this->app->make(Vite::class)->useHotFile(stream_get_meta_data($marker)['uri']);
            config(['app.env' => 'local', 'app.vite_hot_reload' => false]);
            $this->assertFalse($vite->isRunningHot());

            config(['app.vite_hot_reload' => true]);
            $this->assertTrue($vite->isRunningHot());

            config(['app.env' => 'production']);
            $this->assertFalse($vite->isRunningHot());
        } finally {
            fclose($marker);
        }
    }
}
