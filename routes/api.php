<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\MenuController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\RestaurantController;
use App\Http\Controllers\Api\CategoryController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/
// Ruta pública de inicio de sesión
Route::post('/login', [AuthController::class, 'login']);

// Categorías globales públicas (para CustomerMenu y RestaurantPanel)
Route::get('/categories', [CategoryController::class, 'index']);

// Rutas protegidas por autenticación Sanctum
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'userProfile']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/my-restaurant', [RestaurantController::class, 'myRestaurant']);

    // Logo del restaurante (Owner o SuperAdmin)
    Route::post('/restaurants/{id}/logo', [RestaurantController::class, 'uploadLogo']);

    // Endpoints de Superadministrador (Multi-Tenant)
    Route::prefix('superadmin')->group(function () {
        Route::get('/restaurants', [RestaurantController::class, 'index']);
        Route::post('/restaurants', [RestaurantController::class, 'store']);
        Route::patch('/restaurants/{id}/status', [RestaurantController::class, 'toggleStatus']);

        // Gestión maestra de categorías globales
        Route::post('/categories', [CategoryController::class, 'store']);
        Route::delete('/categories/{id}', [CategoryController::class, 'destroy']);
    });
    
    // Aquí podemos mover después las rutas de administración de platillos que requieren dueño o superadmin
});

// Endpoint público para que el comensal vea el menú al escanear el QR
//Route::get('/restaurants/{slug}/menu', [MenuController::class, 'showMenu']);
// Endpoint público para que el comensal vea el menú al escanear el QR (acepta slug o id)
Route::get('/restaurants/{identifier}/menu', [MenuController::class, 'showMenu']);

// Endpoints de administración del restaurante
Route::post('/restaurants/{restaurantId}/dishes', [MenuController::class, 'storeDish']);
Route::put('/restaurants/{restaurantId}/dishes/{dishId}', [MenuController::class, 'updateDish']);
Route::patch('/restaurants/{restaurantId}/dishes/{dishId}', [MenuController::class, 'toggleAvailability']);
Route::delete('/restaurants/{restaurantId}/dishes/{dishId}', [MenuController::class, 'destroyDish']);
Route::patch('/dishes/{id}/toggle-availability', [MenuController::class, 'toggleAvailability']);
Route::post('/restaurants/{restaurantId}/videos', [MenuController::class, 'uploadAndProcessVideo']);
Route::post('/restaurants/{restaurantId}/dishes/{dishId}/photos', [MenuController::class, 'uploadDishPhotos']);
//Route::patch('/dishes/{id}/toggle-availability', [MenuController::class, 'toggleAvailability']);
//Route::post('/restaurants/{restaurantId}/dishes', [MenuController::class, 'storeDish']);
//Route::post('/restaurants/{restaurantId}/videos', [MenuController::class, 'uploadAndProcessVideo']);
// Categorías y Tags propios del restaurante (persistentes)
Route::post('/restaurants/{restaurantId}/categories', [CategoryController::class, 'storeForRestaurant']);
Route::delete('/restaurants/{restaurantId}/categories/{id}', [CategoryController::class, 'destroyForRestaurant']);
Route::get('/restaurants/{restaurantId}/tags', [MenuController::class, 'getRestaurantTags']);
Route::post('/restaurants/{restaurantId}/tags', [MenuController::class, 'storeRestaurantTag']);
Route::delete('/restaurants/{restaurantId}/tags/{tagId}', [MenuController::class, 'destroyRestaurantTag']);
