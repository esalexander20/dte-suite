<?php

declare(strict_types=1);

use App\Http\Controllers\DteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| DTE Compliance Suite — API Routes
|--------------------------------------------------------------------------
|
| All routes in this file are automatically prefixed with /api by the
| RouteServiceProvider and protected by the 'api' middleware group
| (throttle, Sanctum token authentication, etc.).
|
| DTE Endpoints:
|   POST /api/dte/transmit   Sign and (stub) transmit a DTE document to MH
|   GET  /api/dte/{id}       Retrieve a DTE document by ID
|
| Future endpoints (tracked in B-020 / B-021):
|   POST /api/dte/{id}/retransmit   Re-attempt MH transmission for a document
|   GET  /api/tenants                List tenants (admin)
|   POST /api/tenants                Create a tenant (admin)
|
*/

// ---------------------------------------------------------------------------
// DTE Document endpoints
// ---------------------------------------------------------------------------

Route::post('/dte/transmit', [DteController::class, 'transmit'])
    ->name('dte.transmit');
// ->middleware(['auth:sanctum', 'verified.tenant']); // TODO B-020: add auth

Route::get('/dte/{id}', [DteController::class, 'show'])
    ->name('dte.show')
    ->whereNumber('id');
// ->middleware(['auth:sanctum']); // TODO B-020: add auth
