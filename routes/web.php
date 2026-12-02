<?php

use App\Http\Controllers\Admin\AuditoriaController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AseguradoraController;
use App\Http\Controllers\CarteraController;
use App\Http\Controllers\CatMineralController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\CotizadorController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LandingPageSettingsController;
use App\Http\Controllers\PolizaController;
use App\Http\Controllers\PortalAgenciaController;
use App\Http\Controllers\PrecioMineralController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RamoController;
use App\Http\Controllers\RemoteMonitorController;
use App\Http\Controllers\RiesgoController;
use App\Http\Controllers\Titulo360Controller;
use App\Models\Aseguradora;
use App\Models\Setting;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    $settings = Setting::where('group', 'like', 'landing_%')->get()->pluck('value', 'key');
    $aseguradoras = Aseguradora::whereNotNull('logo')->get(['nombre', 'logo']);

    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
        'settings' => $settings,
        'aseguradoras' => $aseguradoras,
    ]);
});

Route::get('/politica-privacidad', function () {
    return Inertia::render('PrivacyPolicy');
})->name('privacy.policy');

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::resource('clientes', ClienteController::class)->middleware('can.access:clientes');
    Route::resource('aseguradoras', AseguradoraController::class)->middleware('can.access:aseguradoras');
    Route::resource('ramos', RamoController::class)->except(['show'])->middleware('can.access:ramos');
    Route::resource('riesgos', RiesgoController::class)->middleware('can.access:riesgos');
    Route::get('/polizas/export', [PolizaController::class, 'export'])->name('polizas.export')->middleware('can.access:polizas');
    Route::post('/polizas/cotizar', [PolizaController::class, 'validateSoap'])->name('polizas.cotizar')->middleware('can.access:polizas');
    Route::resource('polizas', PolizaController::class)->middleware('can.access:polizas');
    Route::get('/renovaciones', [PolizaController::class, 'renewals'])->name('polizas.renewals')->middleware('can.access:renovaciones');
    Route::post('/polizas/{poliza}/liquidar', [PolizaController::class, 'liquidate'])->name('polizas.liquidate')->middleware('can.access:renovaciones');
    Route::post('/polizas/{poliza}/enviar', [PolizaController::class, 'sendToInsurance'])->name('polizas.send-to-insurance')->middleware('can.access:polizas');
    Route::post('/polizas/{poliza}/finalizar-renovacion', [PolizaController::class, 'finalizeRenewal'])->name('polizas.finalize-renewal')->middleware('can.access:renovaciones');
    Route::delete('/polizas/{poliza}/cancelar', [PolizaController::class, 'cancelRenewal'])->name('polizas.cancel-renewal')->middleware('can.access:renovaciones');

    // Cartera y Abonos
    Route::group(['middleware' => 'can.access:cartera'], function () {
        Route::get('/cartera/export', [CarteraController::class, 'export'])->name('cartera.export');
        Route::get('/cartera', [CarteraController::class, 'index'])->name('cartera.index');
        Route::get('/cartera/{id}', [CarteraController::class, 'show'])->name('cartera.show');
        Route::delete('/cartera/{id}', [CarteraController::class, 'destroy'])->name('cartera.destroy');
        Route::post('/cartera/{id}/abonos', [CarteraController::class, 'storeAbono'])->name('cartera.abonos.store');
        Route::delete('/cartera/abonos/{id}', [CarteraController::class, 'destroyAbono'])->name('cartera.abonos.destroy');
    });

    // CMS Landing Page
    Route::get('/settings/landing', [LandingPageSettingsController::class, 'index'])->name('settings.landing.index');
    Route::post('/settings/landing', [LandingPageSettingsController::class, 'update'])->name('settings.landing.update');

    // Administración de Usuarios
    Route::get('/admin/users', [UserController::class, 'index'])->name('admin.users.index');
    Route::post('/admin/users', [UserController::class, 'store'])->name('admin.users.store');
    Route::put('/admin/users/{user}', [UserController::class, 'update'])->name('admin.users.update');
    Route::post('/admin/users/{user}/password-reset', [UserController::class, 'sendPasswordResetLink'])->name('admin.users.password.reset');

    // Módulos Nuevos: Portales y Minerales
    Route::resource('portales', PortalAgenciaController::class)->middleware('can.access:portales');
    Route::resource('minerales', PrecioMineralController::class)->names('minerales')->middleware('can.access:minerales');
    Route::resource('cat-minerales', CatMineralController::class)->names('cat-minerales')->middleware('can.access:minerales');
    Route::resource('titulos-360', Titulo360Controller::class)->names('titulos-360');

    // Cotizador de Seguros con IA
    Route::get('/cotizador', [CotizadorController::class, 'index'])->name('cotizador.index');

    // Administración de Auditoría
    Route::get('/admin/auditoria', [AuditoriaController::class, 'index'])
        ->middleware('can.access:auditoria')
        ->name('admin.auditoria.index');

    // Módulo Especial: Examen Sistemas Distribuidos
    Route::get('/sistemas-distribuidos', [RemoteMonitorController::class, 'index'])->name('remote.monitor');
    Route::post('/sistemas-distribuidos/simular', [RemoteMonitorController::class, 'simulate'])->name('remote.simulate');
});

require __DIR__.'/auth.php';
