<?php

use App\Health\Controllers\HealthController;
use App\Modules\Guest\Controllers\GuestController;
use App\Modules\Identity\Controllers\AuthController;
use App\Modules\Identity\Controllers\StaffController;
use App\Modules\Inventory\Controllers\InventoryController;
use App\Modules\Property\Controllers\PropertyController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public Health & System Metadata (Wave 0)
    Route::get('/health/live', [HealthController::class, 'live'])->name('api.v1.health.live');
    Route::get('/health/ready', [HealthController::class, 'ready'])->name('api.v1.health.ready');
    Route::get('/system/info', [HealthController::class, 'systemInfo'])->name('api.v1.system.info');

    // Authentication (Wave 1 - M02)
    Route::post('/auth/login', [AuthController::class, 'login'])->name('api.v1.auth.login');

    // Authenticated & Property-Scoped Routes (BR-058, BR-059, BR-060)
    Route::middleware(['auth:sanctum', 'pms.property'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        // M01 Property & Versioned Tax Rules
        Route::get('/properties', [PropertyController::class, 'index']);
        Route::get('/property/settings', [PropertyController::class, 'settings'])->middleware('pms.permission:settings.view');
        Route::patch('/property/settings', [PropertyController::class, 'updateSettings'])->middleware('pms.permission:settings.manage');
        Route::get('/property/tax-rules', [PropertyController::class, 'taxRules'])->middleware('pms.permission:settings.view');
        Route::post('/property/tax-rules', [PropertyController::class, 'storeTaxRule'])->middleware('pms.permission:settings.manage');

        // M02 Staff & RBAC
        Route::get('/staff', [StaffController::class, 'index'])->middleware('pms.permission:staff.manage');
        Route::post('/staff', [StaffController::class, 'store'])->middleware('pms.permission:staff.manage');
        Route::post('/staff/{id}/deactivate', [StaffController::class, 'deactivate'])->middleware('pms.permission:staff.deactivate');
        Route::get('/roles', [StaffController::class, 'roles'])->middleware('pms.permission:rbac.manage');
        Route::put('/roles/{roleId}/permissions', [StaffController::class, 'updateRolePermissions'])->middleware('pms.permission:rbac.manage');

        // M04 & M05 Inventory, Blocks, Rates & Deterministic Tax Quote
        Route::get('/room-types', [InventoryController::class, 'roomTypes'])->middleware('pms.permission:inventory.view');
        Route::post('/room-types', [InventoryController::class, 'storeRoomType'])->middleware('pms.permission:inventory.manage_setup');
        Route::get('/rooms', [InventoryController::class, 'rooms'])->middleware('pms.permission:inventory.view');
        Route::get('/inventory/availability', [InventoryController::class, 'availability'])->middleware('pms.permission:inventory.view');
        Route::post('/inventory/room-blocks', [InventoryController::class, 'createRoomBlock'])->middleware('pms.permission:inventory.manage_blocks');
        Route::get('/inventory/drift-audit', [InventoryController::class, 'auditDrift'])->middleware('pms.permission:inventory.manage_setup');
        Route::get('/rate-plans', [InventoryController::class, 'ratePlans'])->middleware('pms.permission:rates.view');
        Route::post('/rates/quote', [InventoryController::class, 'quote'])->middleware('pms.permission:rates.view');

        // M08 Guest Directory, PII Reveal & Survivorship Merge
        Route::get('/guests', [GuestController::class, 'index'])->middleware('pms.permission:guests.view');
        Route::post('/guests', [GuestController::class, 'store'])->middleware('pms.permission:guests.create');
        Route::get('/guests/duplicates', [GuestController::class, 'duplicates'])->middleware('pms.permission:guests.merge');
        Route::post('/guests/merge', [GuestController::class, 'merge'])->middleware('pms.permission:guests.merge');
        Route::get('/guests/{id}', [GuestController::class, 'show'])->middleware('pms.permission:guests.view');
        Route::post('/guests/{id}/reveal-pii', [GuestController::class, 'revealPii'])->middleware('pms.permission:guests.view_pii');
    });
});
