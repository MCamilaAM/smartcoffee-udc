<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DespachoCocinaController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\ReservaPagoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| EnrutadorAPI_Gateway (IAPI_MovilREST / IAPI_WebREST — Capa 2)
|--------------------------------------------------------------------------
| Todas las rutas protegidas atraviesan obligatoriamente ControlAccesoRBAC (RNF-04).
| Alcance: Casos de Uso del Sistema de Prioridad Alta (CUS-01, 02, 03, 04, 05, 07, 08, 10, 11).
*/

Route::get('/salud', fn () => response()->json([
    'estado' => 'ok',
    'sistema' => 'SmartCoffee UDC — API RESTful',
    'sede' => 'Universidad de Cartagena — Piedra de Bolívar',
    'hora_servidor' => now()->format('Y-m-d H:i:s'),
    'ws_url' => config('smartcoffee.ws_public_url'),
]));

// --- CUS-01 (Públicas: Autorregistro Cliente, Verificación Correo, Inicio de Sesión) ---
Route::prefix('auth')->group(function () {
    Route::post('/registro-cliente', [AuthController::class, 'registrarCliente']);
    Route::post('/verificar-correo', [AuthController::class, 'verificarCorreo']);
    Route::post('/reenviar-verificacion', [AuthController::class, 'reenviarVerificacion']);
    Route::post('/login', [AuthController::class, 'iniciarSesion']);
    Route::get('/buzon-sandbox', [AuthController::class, 'buzonCorreosSandbox']);
});

// --- CUS-04 (Webhook asíncrono y consulta de Pasarela Entidad Financiera - IC-03) ---
Route::prefix('pagos')->group(function () {
    Route::get('/pasarela/{referencia}', [ReservaPagoController::class, 'detallePasarela']);
    Route::post('/webhook', [ReservaPagoController::class, 'recibirWebhookPago']);
});

// --- Rutas protegidas por ControlAccesoRBAC (JWT obligatorio) ---
Route::middleware('rbac')->group(function () {
    Route::get('/auth/perfil', [AuthController::class, 'perfil']);

    // --- CLIENTE: CUS-02, CUS-03, CUS-04, CUS-05 ---
    Route::middleware('rbac:CLIENTE')->group(function () {
        Route::get('/menu/hoy', [MenuController::class, 'consultarMenuDisponible']);
        Route::post('/reservas', [ReservaPagoController::class, 'solicitarReserva']);
        Route::get('/reservas/mia', [ReservaPagoController::class, 'reservaActiva']);
        Route::post('/pagos/iniciar', [ReservaPagoController::class, 'procesarPagoEnLinea']);
        Route::get('/reservas/{idReserva}/comprobante', [ReservaPagoController::class, 'consultarComprobante']);
    });

    // --- DESPACHADOR: CUS-07, CUS-08, CUS-10 (Alistamiento consolidado) ---
    Route::middleware('rbac:DESPACHADOR,ADMINISTRADOR_GENERAL')->group(function () {
        Route::post('/despacho/validar-qr', [DespachoCocinaController::class, 'validarComprobante']);
        Route::post('/despacho/entregar/{idReserva}', [DespachoCocinaController::class, 'registrarEntregaAlmuerzo']);
        Route::get('/despacho/alistamiento', [DespachoCocinaController::class, 'consultarAlistamiento']);
    });

    // --- PERSONAL DE COCINA: CUS-10 (Exclusivamente Pedidos Especiales en tiempo real) ---
    Route::middleware('rbac:PERSONAL_COCINA,ADMINISTRADOR_GENERAL')->group(function () {
        Route::get('/cocina/especiales', [DespachoCocinaController::class, 'consultarEspeciales']);
        Route::patch('/cocina/especiales/{idReserva}/estado', [DespachoCocinaController::class, 'cambiarEstadoPreparacion']);
    });

    // --- ADMINISTRADOR GENERAL: CUS-11 (Menú, Tarifas, Cupos, Parámetros) + CUS-01 Parte B (Personal) + Auditoría ---
    Route::middleware('rbac:ADMINISTRADOR_GENERAL')->prefix('admin')->group(function () {
        Route::get('/configuracion-menu', [MenuController::class, 'cargarParametrosVigentes']);
        Route::post('/menu/publicar', [MenuController::class, 'publicarMenuDiario']);
        Route::put('/parametros', [MenuController::class, 'actualizarParametros']);
        Route::get('/personal', [AuthController::class, 'listarPersonal']);
        Route::post('/personal', [AuthController::class, 'gestionarPersonal']);
        Route::put('/personal/{idPersona}', [AuthController::class, 'actualizarPersonal']);
        Route::get('/auditoria', [AuthController::class, 'auditoriaReciente']);
    });
});
