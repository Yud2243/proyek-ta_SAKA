<?php

use App\Http\Controllers\Api\AdminAccessController;
use App\Http\Controllers\Api\ArticleController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\RepositoryController;
use App\Http\Controllers\Api\RepositoryImageController;
use App\Http\Controllers\Api\WebsiteController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\WebsiteProductPriceController;
use App\Http\Controllers\WebsitePublicationController;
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

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/websites', [WebsiteController::class, 'index']);
        Route::get('/activity', [ActivityController::class, 'index']);
        Route::get('/activity.csv', [ActivityController::class, 'export']);

        Route::prefix('/websites/{website:slug}')
            ->middleware('website.access')
            ->group(function () {
                Route::middleware('role:super_admin')->group(function () {
                    Route::put('/admins/{user}/permissions', [AdminAccessController::class, 'update']);
                    Route::delete('/admins/{user}', [AdminAccessController::class, 'destroy']);
                    Route::get('/repository', [RepositoryController::class, 'show']);
                    Route::put('/repository', [RepositoryController::class, 'update']);
                    Route::post('/repository/check', [RepositoryController::class, 'check'])
                        ->middleware('throttle:6,1,github-repository-check');
                });

                Route::get('/repository/json', [RepositoryController::class, 'readJson']);
                Route::put('/repository/json', [RepositoryController::class, 'publishJson']);
                Route::patch('/repository/json/records/{index}', [RepositoryController::class, 'updateMappedRecord'])
                    ->whereNumber('index');
                Route::post('/repository/images', [RepositoryImageController::class, 'store']);
                Route::get('/repository/publications', [WebsitePublicationController::class, 'index']);
                Route::post('/repository/publications/{publication}/check', [WebsitePublicationController::class, 'check'])
                    ->middleware('throttle:12,1,github-publication-check');
                Route::post('/articles/import-markdown', [ArticleController::class, 'importMarkdown']);
                Route::post('/articles/{article}/publish', [ArticleController::class, 'publish']);
                Route::put('/products/{product}/public-price', [WebsiteProductPriceController::class, 'update']);
                Route::apiResource('products', ProductController::class);
                Route::apiResource('articles', ArticleController::class);
            });
    });
});

Route::prefix('v1/sites/{website:slug}')->middleware(['catalog.auth', 'catalog.throttle'])->group(function () {
    Route::get('/products', [CatalogController::class, 'products']);
    Route::get('/articles', [CatalogController::class, 'articles']);
});
