<?php

use App\Http\Controllers\Api\AliadosController;
use Illuminate\Support\Facades\Route;

/*
| API para apps aliadas (Papeat, Safebill, ...). Contrato: "Integración con apps aliadas", v1.
| Cada app se identifica con su llave: Authorization: Bearer <llave>.
*/
Route::prefix('v1/aliados')
    ->middleware(['app.aliada', 'throttle:aliados'])
    ->group(function () {
        Route::get('/cuentas/{ruc}', [AliadosController::class, 'cuenta'])->name('api.aliados.cuenta');
    });
