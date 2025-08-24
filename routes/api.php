<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AuthController;
use App\Http\Controllers\HorarioController;
use App\Http\Controllers\InscripcionController;
use App\Http\Controllers\InstructorController;
use App\Http\Controllers\NoticiaController;
use App\Http\Controllers\TallerController;
use App\Http\Controllers\TestController;
use App\Http\Controllers\PagoPDFController;

/* =========================
   SALUD / PING
   ========================= */
Route::get('/ping', function () {
    return response()->json(['message' => 'Conectado con Laravel ✅']);
});

/* =========================
   AUTH
   ========================= */
Route::post('/registro', [AuthController::class, 'registrar']);
Route::post('/login',    [AuthController::class, 'login']);
Route::put('/usuario/perfil/{id}', [AuthController::class, 'actualizarPerfil']); // (de tu bloque)

/* =========================
   NOTICIAS (públicas)
   ========================= */
Route::get(   '/noticias',      [NoticiaController::class,'index']);
Route::post(  '/noticias',      [NoticiaController::class, 'store']);
Route::get(   '/noticias/{id}', [NoticiaController::class, 'show']);
Route::put(   '/noticias/{id}', [NoticiaController::class, 'update']);
Route::delete('/noticias/{id}', [NoticiaController::class, 'destroy']);

/* =========================
   HORARIOS (según tu bloque)
   ========================= */
// Nota: tu index actual acepta {id_maestro}; conservamos ambos para compatibilidad.
Route::get('/horarios', [HorarioController::class, 'index']);
Route::prefix('horarios')->group(function () {
    Route::get(   '/{id_maestro}', [HorarioController::class,'index']);
    Route::post(  '/',             [HorarioController::class, 'store']);
    Route::put(   '/{id_maestro}', [HorarioController::class, 'update']);
    Route::delete('/{id_maestro}', [HorarioController::class, 'destroy']);
});

/* =========================
   TALLERES / INSTRUCTOR (públicas)
   ========================= */
Route::get('/talleres',                [TallerController::class, 'index']);
Route::get('/talleres/{id}/alumnos',   [TallerController::class,'alumnosPorTaller']);
Route::get('instructor/alumnos/{usuario_id}', [InstructorController::class, 'alumnosPorInstructor']);
Route::get('/instructor/datos/{id}',   [InstructorController::class, 'obtenerDatos']);
Route::delete('/alumnos/{id}',         [InstructorController::class, 'eliminarAlumno']);
Route::get('/alumnos/{id}/completo',   [InstructorController::class, 'obtenerAlumnoCompleto']);

/* =========================
   RUTAS PROTEGIDAS (Sanctum)
   ========================= */
Route::middleware('auth:sanctum')->group(function () {

    // Inscripción / Reinscripción (ambos bloques)
    Route::post('/inscripcion',              [InscripcionController::class, 'store']);
    Route::get( '/inscripcion/usuario',      [InscripcionController::class, 'obtenerPorUsuario']);
    Route::put( '/reinscripcion',            [InscripcionController::class, 'updateReinscripcion']);

    // Admin de inscripciones (tu bloque)
    Route::get(   '/inscripciones/pendientes',    [InscripcionController::class, 'listarPendientes']);
    Route::put(   '/inscripciones/aceptar/{id}',  [InscripcionController::class, 'aceptarInscripcion']);
    Route::delete('/inscripciones/rechazar/{id}', [InscripcionController::class, 'rechazarInscripcion']);

    // Pagos (tu bloque)

Route::prefix('pagos')->group(function () {
    // Tabla "Mis pagos"
    Route::get('mis', [PagoPDFController::class, 'misPagos']);

    // Orden de Inscripción/Reinscripción (?fecha=YYYY-MM opcional)
    Route::get('pdf/{alumno_id}', [PagoPDFController::class, 'generarOrdenPago']);

    // Orden de Mensualidad (por mensualidad_id ya existente)
    Route::get('pdf/mensualidad/{mensualidad_id}', [PagoPDFController::class, 'generarMensualidadPDF']);

    // Generar/Reutilizar mensualidad por alumno y mes (?mes=YYYY-MM)
    Route::get('pdf/mensualidad/alumno/{alumno_id}', [PagoPDFController::class, 'generarMensualidadPorAlumno']);

    // Descargar SIEMPRE por pago_id (no genera nada)
    Route::get('descargar/{pago_id}', [PagoPDFController::class, 'descargarPorPago']);
});


    // Reinscripción helpers (tu bloque)
    Route::get('/reinscripcion/alumnos',            [InscripcionController::class, 'listarAlumnosDelUsuario']);
    Route::get('/reinscripcion/form/{alumno_id}',   [InscripcionController::class, 'obtenerFormularioPorAlumno']);

    // Instructor (de tu bloque de Juan protegido)
    Route::get('/instructor/alumnos-por-instructor/{usuario_id}', [InstructorController::class, 'alumnosPorInstructor']);

    // Asistencias (de Juan)
    Route::get( '/asistencias',                 [InstructorController::class, 'index']);
    Route::get( '/asistencias/{id}',            [InstructorController::class, 'show']);
    Route::get( '/asistencias/taller/{taller_id}', [InstructorController::class, 'byTaller']);
    Route::post('/asistencias',                 [InstructorController::class, 'store']);
    Route::put( '/asistencias/{id}',            [InstructorController::class, 'update']);
    Route::post('/asistencias/toggle',          [InstructorController::class, 'toggle']);
});
Route::middleware('auth:sanctum')->group(function () {
    Route::put('/password', [AuthController::class, 'changePassword']);
});

Route::post('/password/reset-curp', [AuthController::class, 'resetPasswordByCurp'])
    ->middleware('throttle:10,1'); // limita 10 intentos por minuto

    Route::middleware('auth:sanctum')->group(function () {
    Route::get('/mis-inscripciones', [InscripcionController::class, 'misInscripciones']);
});
