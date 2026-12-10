<?php

use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\ShippingLabelController;
use App\Http\Middleware\EnsureShipmentOwner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\EncryptHistoryMiddleware;
use Inertia\Inertia;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\RegisteredUserController;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.store');
});

Route::middleware(['auth', EncryptHistoryMiddleware::class])->group(function () {
    Route::get('/dashboard', [ShipmentController::class, 'create'])->name('dashboard');
    Route::post('/logout', function (Request $request, AuthenticatedSessionController $sessions) {
        $response = $sessions->destroy($request);
        Inertia::clearHistory();

        return $response;
    })->name('logout');
    Route::post('/shipments', [ShipmentController::class, 'store'])->name('shipments.store');
    Route::get('/shipments/{shipment}/review', [ShipmentController::class, 'review'])
        ->middleware(EnsureShipmentOwner::class)
        ->name('shipments.review');
    Route::post('/shipments/{shipment}/confirm', [ShipmentController::class, 'confirm'])
        ->middleware(EnsureShipmentOwner::class)
        ->name('shipments.confirm');

    Route::get('/labels', [ShippingLabelController::class, 'index'])->name('labels.index');
    Route::get('/labels/{label}', [ShippingLabelController::class, 'show'])->name('labels.show');
    Route::get('/labels/{label}/details', [ShippingLabelController::class, 'details'])->name('labels.details');
    Route::get('/labels/{label}/download', [ShippingLabelController::class, 'download'])->name('labels.download');
});
