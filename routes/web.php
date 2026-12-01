<?php

use App\Http\Controllers\AsignacionController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportacionController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\UsuarioPanelController;
use App\Http\Middleware\EnsureActiveUser;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:5,1');
});

Route::middleware(['auth', EnsureActiveUser::class])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::patch('/perfil', [PerfilController::class, 'update'])->name('perfil.update');
    Route::put('/perfil/password', [PerfilController::class, 'updatePassword'])->name('perfil.password.update');
    Route::get('/clientes', [ClienteController::class, 'index'])->name('clientes.index');
    Route::post('/clientes', [ClienteController::class, 'store'])->name('clientes.store');
    Route::patch('/clientes/{id}', [ClienteController::class, 'update'])->whereNumber('id')->name('clientes.update');
    Route::delete('/clientes/{id}', [ClienteController::class, 'destroy'])->whereNumber('id')->name('clientes.destroy');
    foreach (['aplicativos', 'modulos'] as $catalogo) {
        Route::get('/'.$catalogo, [CatalogoController::class, 'index'])->defaults('catalogo', $catalogo)->name($catalogo.'.index');
        Route::post('/'.$catalogo, [CatalogoController::class, 'store'])->defaults('catalogo', $catalogo)->name($catalogo.'.store');
        Route::patch('/'.$catalogo.'/{id}', [CatalogoController::class, 'update'])->whereNumber('id')->defaults('catalogo', $catalogo)->name($catalogo.'.update');
        Route::delete('/'.$catalogo.'/{id}', [CatalogoController::class, 'destroy'])->whereNumber('id')->defaults('catalogo', $catalogo)->name($catalogo.'.destroy');
    }
    Route::get('/asignaciones', [AsignacionController::class, 'index'])->name('asignaciones.index');
    Route::post('/asignaciones', [AsignacionController::class, 'store'])->name('asignaciones.store');
    Route::post('/asignaciones/probar-conexion', [AsignacionController::class, 'testConnection'])->middleware('throttle:10,1')->name('asignaciones.probar-conexion');
    Route::get('/clientes/{id}/ultima-conexion', [AsignacionController::class, 'latestConnection'])->whereNumber('id')->name('clientes.ultima-conexion');
    Route::patch('/asignaciones/{id}', [AsignacionController::class, 'update'])->whereNumber('id')->name('asignaciones.update');
    Route::delete('/asignaciones/{id}', [AsignacionController::class, 'destroy'])->whereNumber('id')->name('asignaciones.destroy');
    Route::get('/asignaciones/{id}/modulos', [AsignacionController::class, 'modules'])->whereNumber('id')->name('asignaciones.modulos');
    Route::get('/asignaciones/{id}/ingresos', [AsignacionController::class, 'ingresos'])->whereNumber('id')->name('asignaciones.ingresos');
    Route::post('/asignaciones/{id}/modulos/{moduleId}', [AsignacionController::class, 'updateModule'])->whereNumber('id')->whereNumber('moduleId')->name('asignaciones.modulos.update');
    Route::get('/usuarios', [UsuarioPanelController::class, 'index'])->name('usuarios.index');
    Route::post('/usuarios', [UsuarioPanelController::class, 'store'])->name('usuarios.store');
    Route::patch('/usuarios/{id}', [UsuarioPanelController::class, 'update'])->whereNumber('id')->name('usuarios.update');
    Route::delete('/usuarios/{id}', [UsuarioPanelController::class, 'destroy'])->whereNumber('id')->name('usuarios.destroy');
    Route::get('/reportes', ReporteController::class)->name('reportes.index');
    Route::get('/importaciones', [ImportacionController::class, 'index'])->name('importaciones.index');
    Route::post('/importaciones/probar', [ImportacionController::class, 'test'])->middleware('throttle:10,1')->name('importaciones.probar');
    Route::post('/importaciones', [ImportacionController::class, 'store'])->middleware('throttle:5,1')->name('importaciones.store');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
});
