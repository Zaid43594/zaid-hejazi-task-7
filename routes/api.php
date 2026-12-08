<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\RBAC\RoleController;
use Illuminate\Support\Facades\Route;

// Public
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Authenticated
Route::middleware('auth:api')->group(function () {

    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Roles & permissions management
    Route::get('/permissions', [RoleController::class, 'permissions'])
        ->middleware('permission:permissions.viewAll');

    Route::get('/roles', [RoleController::class, 'index'])
        ->middleware('permission:role.viewAll');

    Route::post('/roles', [RoleController::class, 'store'])
        ->middleware('permission:role.create');

    Route::get('/roles/{role}', [RoleController::class, 'show'])
        ->middleware('permission:role.view');

    Route::put('/roles/{role}', [RoleController::class, 'update'])
        ->middleware('permission:role.update');

    Route::delete('/roles/{role}', [RoleController::class, 'destroy'])
        ->middleware('permission:role.delete');

    Route::get('/roles/{role}/permissions', [RoleController::class, 'rolePermission'])
        ->middleware('permission:role.viewPermissions');

    Route::post('/roles/{role}/permissions', [RoleController::class, 'addPermission'])
        ->middleware('permission:role.assignPermission');

    Route::delete('/roles/{role}/permissions', [RoleController::class, 'removePermission'])
        ->middleware('permission:role.removePermission');

    Route::post('/roles/{role}/assign-user', [RoleController::class, 'assignRoleToUser'])
        ->middleware('permission:role.assignUser');
});