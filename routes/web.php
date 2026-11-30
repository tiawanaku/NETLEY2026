<?php

use App\Filament\Admin\Support\ModoMenu;
use App\Http\Controllers\FrontpageController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\DocumentoController;
use App\Http\Controllers\Portal\LoginController;
use Illuminate\Support\Facades\Route;

Route::get('/', [FrontpageController::class, 'index'])->name('frontpage');
Route::post('/consultas', [FrontpageController::class, 'storeConsulta'])->name('frontpage.consulta.store');
Route::post('/opiniones', [FrontpageController::class, 'storeTestimonio'])->name('frontpage.testimonio.store');

// Interruptor del menú lateral del panel admin (ver App\Filament\Admin\Support\ModoMenu):
// solo guarda la cookie y vuelve a la página de donde vino, para que el menú
// (armado del lado del servidor) se recalcule con el nuevo modo.
Route::get('/admin/menu-modo/{valor}', function (string $valor) {
    return back()->withCookie(cookie(
        ModoMenu::COOKIE,
        $valor === 'simple' ? '1' : '0',
        60 * 24 * 365,
    ));
})->middleware(['web', 'auth'])->whereIn('valor', ['simple', 'completo'])->name('admin.menu-modo.set');

Route::prefix('portal')->name('portal.')->group(function () {
    Route::middleware('guest:cliente')->group(function () {
        Route::get('/login', [LoginController::class, 'show'])->name('login');
        Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
    });

    Route::middleware('auth:cliente')->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
        Route::post('/casos/{caso}/documentos', [DocumentoController::class, 'store'])->name('documentos.store');
        Route::get('/documentos/{documento}/descargar', [DocumentoController::class, 'descargar'])->name('documentos.descargar');
    });
});

// Ver (en el navegador) un documento de un caso desde el panel admin: fichas
// "Fs. Juzgado" / "Fs. Fiscalía" y "Alarma" de Datos judiciales.
Route::get('/admin/documentos-caso/{documento}', function (App\Models\DocumentoCliente $documento) {
    $disk = Illuminate\Support\Facades\Storage::disk(config('filament.default_filesystem_disk'));

    abort_if(blank($documento->ruta) || ! $disk->exists($documento->ruta), 404);

    return $disk->response($documento->ruta, basename($documento->ruta), ['Content-Disposition' => 'inline; filename="'.basename($documento->ruta).'"']);
})->middleware(['web', 'auth'])->name('admin.documentos-caso.ver');

// Recibo de un pago en PDF, para verlo e imprimirlo dentro del panel
// (ventana flotante del paso 3 de Cliente ejecutivo / Nuevo proceso).
Route::get('/admin/recibos/{pago}/ver', function (App\Models\Pago $pago) {
    $pdf = Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.recibo-pago', ['pago' => $pago->load(['cliente', 'caso'])]);

    return response($pdf->output(), 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'inline; filename="recibo-'.$pago->nro_recibo.'.pdf"',
    ]);
})->middleware(['web', 'auth'])->name('admin.recibo-pago.ver');
