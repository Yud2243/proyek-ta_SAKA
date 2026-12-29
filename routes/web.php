<?php

use App\Http\Controllers\ArticleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SitePreviewController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WebsiteServiceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/sites/{site:slug}', SiteController::class)->name('sites.show');
    Route::get('/sites/{site:slug}/preview/{type?}/{slug?}', SitePreviewController::class)
        ->whereIn('type', ['produk', 'artikel'])->name('sites.preview');
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::resource('products', ProductController::class)->except('show');
    Route::post('/articles/internal-links', [ArticleController::class, 'internalLinks'])->name('articles.internal-links');
    Route::delete('/articles/{article}/schedule', [ArticleController::class, 'cancelSchedule'])->name('articles.schedule.destroy');
    Route::resource('articles', ArticleController::class)->except('show');
    Route::prefix('sites/{site:slug}')->name('sites.')->scopeBindings()->group(function () {
        Route::resource('services', WebsiteServiceController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    });

    Route::middleware('role:super_admin')->group(function () {
        Route::resource('websites', WebsiteController::class)->except('show');
        Route::resource('users', UserController::class)->except('show');
    });
});
