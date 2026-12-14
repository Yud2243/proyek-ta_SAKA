<?php

use App\Http\Controllers\ArticleController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SitePreviewController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WebsiteController;
use App\Http\Controllers\WebsiteRepositoryController;
use App\Providers\RouteServiceProvider;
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

Route::redirect('/', RouteServiceProvider::HOME);
Route::redirect('/home', RouteServiceProvider::HOME);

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
    Route::resource('articles', ArticleController::class)->except('show');

    Route::middleware('role:super_admin')->group(function () {
        Route::resource('websites', WebsiteController::class)->except('show');
        Route::put('/websites/{website}/repository', [WebsiteRepositoryController::class, 'update'])->name('websites.repository.update');
        Route::post('/websites/{website}/repository/check', [WebsiteRepositoryController::class, 'check'])
            ->middleware('throttle:6,1,github-repository-check')->name('websites.repository.check');
        Route::resource('users', UserController::class)->except('show');
    });
});
