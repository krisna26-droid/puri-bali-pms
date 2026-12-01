<?php

use App\Health\Controllers\HealthController;
use App\Modules\Guest\Controllers\GuestController;
use App\Modules\Identity\Controllers\AuthController;
use App\Modules\Identity\Controllers\StaffController;
use App\Modules\Inventory\Controllers\InventoryController;
use App\Modules\Finance\Controllers\FinanceController;
use App\Modules\Finance\Controllers\PaymentHubController;
use App\Modules\Finance\Controllers\ReportsController;
use App\Modules\FrontDesk\Controllers\FrontDeskController;
use App\Modules\Integrations\Controllers\BookingEngineController;
use App\Modules\Integrations\Controllers\ChannelManagerController;
use App\Modules\NightAudit\Controllers\NightAuditController;
use App\Modules\Housekeeping\Controllers\HousekeepingController;
use App\Modules\Housekeeping\Controllers\MaintenanceController;
use App\Modules\Property\Controllers\DashboardController;
use App\Modules\Property\Controllers\PropertyController;
use App\Modules\Reservation\Controllers\ReservationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    // Public Health & System Metadata (Wave 0)
    Route::get('/health/live', [HealthController::class, 'live'])->name('api.v1.health.live');
    Route::get('/health/ready', [HealthController::class, 'ready'])->name('api.v1.health.ready');
    Route::get('/system/info', [HealthController::class, 'systemInfo'])->name('api.v1.system.info');



    // Public Direct Booking Engine Lite (M17) & Signed OTA Inbound Webhook (M18)
    Route::get('/public/booking/{propertyCode}/availability', [BookingEngineController::class, 'availability'])->middleware('throttle:pms-public-booking');
    Route::post('/public/booking/{propertyCode}/reserve', [BookingEngineController::class, 'reserve'])->middleware('throttle:pms-public-booking');
    Route::post('/webhooks/ota/{channelCode}', [ChannelManagerController::class, 'inboundOtaBooking'])->middleware('throttle:pms-webhooks');

    // Public Payment Gateway Webhooks (Verified via HMAC/Token + Idempotency)
    Route::post('/webhooks/xendit', [FinanceController::class, 'webhookXendit'])->middleware('throttle:pms-webhooks')->name('api.v1.webhooks.xendit');
    Route::post('/webhooks/flywire', [FinanceController::class, 'webhookFlywire'])->middleware('throttle:pms-webhooks')->name('api.v1.webhooks.flywire');

    // Authentication (Wave 1 - M02)
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:pms-login')->name('api.v1.auth.login');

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

        // M03 Operational Dashboard & Notifications (Wave 2)
        Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
        Route::get('/notifications', [DashboardController::class, 'notifications']);

        // M06 Reservations & Interactive Tape Chart (Wave 2)
        Route::get('/reservations/tape-chart', [ReservationController::class, 'tapeChart'])->middleware('pms.permission:reservations.view');
        Route::get('/reservations', [ReservationController::class, 'index'])->middleware('pms.permission:reservations.view');
        Route::post('/reservations', [ReservationController::class, 'store'])->middleware('pms.permission:reservations.create');
        Route::get('/reservations/{id}', [ReservationController::class, 'show'])->middleware('pms.permission:reservations.view');
        Route::post('/reservations/{id}/cancel', [ReservationController::class, 'cancel'])->middleware('pms.permission:reservations.cancel');
        Route::post('/reservations/{id}/no-show', [ReservationController::class, 'noShow'])->middleware('pms.permission:reservations.cancel');
        Route::post('/reservations/{id}/notes', [ReservationController::class, 'addNote'])->middleware('pms.permission:reservations.create');

        // M07 Front Desk Operations (4-Gate Check-In, Walk-In, Room Move, Check-Out, Rush Pin)
        Route::get('/front-desk/queue', [FrontDeskController::class, 'queue'])->middleware('pms.permission:frontdesk.view');
        Route::post('/front-desk/walk-in', [FrontDeskController::class, 'walkIn'])->middleware('pms.permission:frontdesk.checkin');
        Route::post('/reservations/{id}/check-in', [FrontDeskController::class, 'checkIn'])->middleware('pms.permission:frontdesk.checkin');
        Route::post('/reservations/{id}/room-move', [FrontDeskController::class, 'roomMove'])->middleware('pms.permission:frontdesk.room_move');
        Route::post('/reservations/{id}/check-out', [FrontDeskController::class, 'checkOut'])->middleware('pms.permission:frontdesk.checkout');
        Route::post('/rooms/{roomId}/rush', [FrontDeskController::class, 'pinRush'])->middleware('pms.permission:frontdesk.view');

        // M09 Mobile-First Housekeeping (Wave 3 — 6-State Confirmation + BR-024 Data Minimization)
        Route::get('/housekeeping/board', [HousekeepingController::class, 'board'])->middleware('pms.permission:housekeeping.view');
        Route::patch('/housekeeping/rooms/{roomId}/status', [HousekeepingController::class, 'updateRoomStatus'])->middleware('pms.permission:housekeeping.update_status');
        Route::post('/housekeeping/discrepancies', [HousekeepingController::class, 'reportDiscrepancy'])->middleware('pms.permission:housekeeping.report_discrepancy');

        // M10 Maintenance & OOS/OOO Room Restrictions (Wave 3)
        Route::get('/maintenance/tickets', [MaintenanceController::class, 'tickets'])->middleware('pms.permission:maintenance.view');
        Route::post('/maintenance/tickets', [MaintenanceController::class, 'storeTicket'])->middleware('pms.permission:maintenance.manage');
        Route::get('/maintenance/restrictions', [MaintenanceController::class, 'restrictions'])->middleware('pms.permission:maintenance.view');
        Route::post('/maintenance/restrictions', [MaintenanceController::class, 'storeRestriction'])->middleware('pms.permission:restrictions.oos');
        Route::post('/maintenance/restrictions/{id}/release', [MaintenanceController::class, 'releaseRestriction'])->middleware('pms.permission:restrictions.release');

        // M11-M14 Finance, Folios, Gateways, SoD Approvals, Cashier Shifts & AR (Wave 4)
        Route::get('/finance/folios', [FinanceController::class, 'folios'])->middleware('pms.permission:finance.view');
        Route::post('/finance/folios', [FinanceController::class, 'createFolio'])->middleware('pms.permission:finance.post_charge');
        Route::get('/finance/folios/{id}', [FinanceController::class, 'showFolio'])->middleware('pms.permission:finance.view');
        Route::post('/finance/folios/{id}/charges', [FinanceController::class, 'postCharge'])->middleware('pms.permission:finance.post_charge');
        Route::post('/finance/folios/{id}/transfer', [FinanceController::class, 'transferItem'])->middleware('pms.permission:finance.post_charge');
        Route::post('/finance/folios/{id}/items/{itemId}/void', [FinanceController::class, 'voidItem'])->middleware('pms.permission:finance.void');
        Route::post('/finance/folios/{id}/payments', [FinanceController::class, 'recordPayment'])->middleware('pms.permission:finance.payment');
        Route::post('/finance/folios/{id}/gateway-link', [FinanceController::class, 'createGatewayLink'])->middleware('pms.permission:finance.payment');
        Route::post('/finance/folios/{id}/transfer-ar', [FinanceController::class, 'transferFolioToAr'])->middleware('pms.permission:ar.manage');

        Route::get('/finance/approvals', [FinanceController::class, 'listApprovals'])->middleware('pms.permission:finance.view');
        Route::post('/finance/approvals', [FinanceController::class, 'requestRefundOrAdjustment'])->middleware('pms.permission:finance.payment');
        Route::post('/finance/approvals/{approvalId}/decide', [FinanceController::class, 'decideApproval'])->middleware('pms.permission:finance.approve_sod');

        Route::get('/finance/shifts', [FinanceController::class, 'shifts'])->middleware('pms.permission:cashier.manage');
        Route::post('/finance/shifts/open', [FinanceController::class, 'openShift'])->middleware('pms.permission:cashier.manage');
        Route::post('/finance/shifts/{shiftId}/close', [FinanceController::class, 'closeShift'])->middleware('pms.permission:cashier.manage');

        Route::get('/finance/ar-accounts', [FinanceController::class, 'arAccounts'])->middleware('pms.permission:ar.manage');
        Route::post('/finance/ar-accounts', [FinanceController::class, 'createArAccount'])->middleware('pms.permission:ar.manage');

        // M15 Idempotent Night Audit (Wave 4)
        Route::get('/night-audit/status', [NightAuditController::class, 'status'])->middleware('pms.permission:night_audit.run');
        Route::post('/night-audit/run', [NightAuditController::class, 'run'])->middleware('pms.permission:night_audit.run');

        // M16 18 Reports & Tamper-Evident Audit Trail (Wave 4)
        Route::get('/reports/catalog', [ReportsController::class, 'catalog'])->middleware('pms.permission:reports.view');
        Route::get('/reports/{code}', [ReportsController::class, 'generate'])->middleware('pms.permission:reports.view');
        Route::get('/audit-logs', [ReportsController::class, 'auditLogs'])->middleware('pms.permission:audit.verify');
        Route::get('/audit-logs/verify-chain', [ReportsController::class, 'verifyAuditChain'])->middleware('pms.permission:audit.verify');

        // M18 Channel Manager Lite (Wave 5)
        Route::get('/channels', [ChannelManagerController::class, 'index'])->middleware('pms.permission:channels.view');
        Route::post('/channels/{channelId}/push-ari', [ChannelManagerController::class, 'pushAri'])->middleware('pms.permission:channels.manage');

        // Wave 7 Dedicated Xendit & Flywire Payment Hub
        Route::get('/payment-gateways/overview', [PaymentHubController::class, 'overview'])->middleware('pms.permission:finance.view');
        Route::post('/payment-gateways/payments/{paymentId}/refund', [PaymentHubController::class, 'refund'])->middleware('pms.permission:finance.approve_sod');
    });
});
