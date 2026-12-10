<?php

use App\Http\Controllers\Api\AdminAccessController;
use App\Http\Controllers\Api\ArticleController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\RepositoryController;
use App\Http\Controllers\Api\WebsiteController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/websites', [WebsiteController::class, 'index']);
        Route::put('/websites/{website:slug}/admins/{user}/permissions', [AdminAccessController::class, 'update'])
            ->middleware(['website.access', 'role:super_admin']);
        Route::delete('/websites/{website:slug}/admins/{user}', [AdminAccessController::class, 'destroy'])
            ->middleware(['website.access', 'role:super_admin']);
        Route::get('/websites/{website:slug}/repository', [RepositoryController::class, 'show'])
            ->middleware(['website.access', 'role:super_admin']);
        Route::put('/websites/{website:slug}/repository', [RepositoryController::class, 'update'])
            ->middleware(['website.access', 'role:super_admin']);
        Route::get('/websites/{website:slug}/repository/json', [RepositoryController::class, 'readJson'])
            ->middleware('website.access');
        Route::put('/websites/{website:slug}/repository/json', [RepositoryController::class, 'publishJson'])
            ->middleware('website.access');
        Route::post('/websites/{website:slug}/repository/images', [RepositoryController::class, 'uploadImage'])
            ->middleware('website.access');

        Route::prefix('/websites/{website:slug}')
            ->middleware('website.access')
            ->group(function () {
                Route::post('/articles/import-markdown', [ArticleController::class, 'importMarkdown']);
                Route::post('/articles/{article}/publish', [ArticleController::class, 'publish']);
                Route::apiResource('products', ProductController::class);
                Route::apiResource('articles', ArticleController::class);
            });
    });
});

Route::prefix('v1/sites/{website:slug}')->middleware(['catalog.auth', 'catalog.throttle'])->group(function () {
    Route::get('/products', [CatalogController::class, 'products']);
    Route::get('/articles', [CatalogController::class, 'articles']);
});
