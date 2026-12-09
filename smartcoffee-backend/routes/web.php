<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Enrutador Web (Capa 1B: Panel Web Responsivo Blade / HTML5)
|--------------------------------------------------------------------------
| Regla estricta de capas (Arq. Soft v1.2, Sección 8.1):
| Las vistas web solo devuelven plantillas Blade; toda lógica y persistencia
| se consume exclusivamente vía API RESTful (/api/*) y WebSocket (WSS).
*/

Route::view('/', 'auth.index')->name('inicio');
Route::view('/login', 'auth.index')->name('login');
Route::view('/admin', 'admin.panel')->name('admin.panel');
Route::view('/cocina', 'cocina.panel')->name('cocina.panel');
Route::view('/despacho', 'despacho.panel')->name('despacho.panel');
Route::view('/cliente', 'cliente.panel')->name('cliente.panel');
Route::get('/pasarela/{referencia}', fn (string $referencia) => view('pasarela.checkout', ['referencia' => $referencia]))
    ->name('pasarela.checkout');
