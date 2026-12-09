<?php

namespace App\Support;

use Illuminate\Foundation\Vite;

class ViteAssets extends Vite
{
    public function isRunningHot(): bool
    {
        return config('app.env') === 'local'
            && config('app.vite_hot_reload')
            && parent::isRunningHot();
    }
}
