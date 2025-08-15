<?php

use App\Http\Controllers\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TestController;
use App\Http\Controllers\InscripcionController;
use App\Http\Controllers\PagoPDFController;
Route::get('/ping', function () {
    return response()->json(['message' => 'Conectado con Laravel ✅']);
});

Route::post('/registro', [AuthController::class, 'registrar']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->post('/inscripcion', [InscripcionController::class, 'store']);
Route::middleware('auth:sanctum')->get('/inscripcion/usuario', [InscripcionController::class, 'obtenerPorUsuario']);
Route::middleware('auth:sanctum')->put('/reinscripcion', [InscripcionController::class, 'updateReinscripcion']);
Route::middleware('auth:sanctum') ->get('/pagos/pdf/{alumno_id}', [PagoPDFController::class, 'generarOrdenPago']);
Route::middleware('auth:sanctum')->get( '/pagos/pdf/mensualidad/{mensualidad_id}', [PagoPDFController::class, 'generarMensualidadPDF']);
Route::middleware('auth:sanctum')->get('/pagos/mis', [PagoPDFController::class, 'misPagos']);

Route::middleware('auth:sanctum')->get(
    '/pagos/pdf/mensualidad/alumno/{alumno_id}',
    [\App\Http\Controllers\PagoPDFController::class, 'generarMensualidadPorAlumno']
);
Route::middleware('auth:sanctum')->get(
    '/reinscripcion/alumnos',
    [\App\Http\Controllers\InscripcionController::class, 'listarAlumnosDelUsuario']
);

Route::middleware('auth:sanctum')->get(
    '/reinscripcion/form/{alumno_id}',
    [\App\Http\Controllers\InscripcionController::class, 'obtenerFormularioPorAlumno']
);





