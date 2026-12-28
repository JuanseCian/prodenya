<?php

use App\Http\Controllers\AuhController;
use App\Http\Controllers\CoberturaSaludController;
use App\Http\Controllers\CudController;
use App\Http\Controllers\DerivacionCasoController;
use App\Http\Controllers\GrupoFamiliarController;
use App\Http\Controllers\IntervencionController;
use App\Http\Controllers\LegajoController;
use App\Http\Controllers\MedidaAbrigoController;
use App\Http\Controllers\ReunaController;
use App\Models\Auh;
use App\Models\Barrio;
use App\Models\Intervencion;
use App\Models\Localidad;
use App\Models\Persona;
use App\Services\Reuna\ReunaDocumentosService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    // Legajos es la única experiencia visible. Estas rutas mantienen enlaces antiguos funcionando.
    Route::middleware('rol:admin,operador,coordinador,profesional,administrativo')->group(function () {
        Route::get('personas/nueva', fn () => redirect()->route('legajos.create'))->name('personas.create');
        Route::get('legajos/create', [LegajoController::class, 'create'])->name('legajos.create');
        Route::get('legajos/create/entramados', [LegajoController::class, 'entramadosPorDni'])
            ->middleware('throttle:coincidencias-legajo')
            ->name('legajos.entramados.buscar');
        Route::get('legajos/create/genero', [LegajoController::class, 'generoPorDni'])
            ->middleware('throttle:coincidencias-legajo')
            ->name('legajos.genero.buscar');
        Route::get('legajos/create/coincidencias', [LegajoController::class, 'coincidencias'])
            ->middleware('throttle:coincidencias-legajo')
            ->name('legajos.coincidencias');
        Route::post('legajos', [LegajoController::class, 'store'])->name('legajos.store');
        Route::patch('/legajos/{legajo}/cerrar', [LegajoController::class, 'cerrar'])->name('legajos.cerrar')->whereNumber('legajo');
        Route::patch('/legajos/{legajo}/reabrir', [LegajoController::class, 'reabrir'])->name('legajos.reabrir')->whereNumber('legajo');
    });

    Route::middleware('rol:admin,administrativo')->group(function () {
        Route::get('/legajos/{legajo}/edit', [LegajoController::class, 'edit'])->name('legajos.edit')->middleware('legajo.abierto')->whereNumber('legajo');
        Route::put('/legajos/{legajo}', [LegajoController::class, 'update'])->name('legajos.update')->middleware('legajo.abierto')->whereNumber('legajo');
        Route::post('/legajos/{legajo}/problematica', [LegajoController::class, 'cambiarProblematica'])->name('legajos.problematica.cambiar')->middleware('legajo.abierto')->whereNumber('legajo');
        Route::post('/legajos/{legajo}/entramados', [LegajoController::class, 'vincularEntramados'])->name('legajos.entramados.vincular')->middleware('legajo.abierto')->whereNumber('legajo');
        Route::post('/legajos/{legajo}/entramados/problematica', [LegajoController::class, 'problematicaDesdeEntramados'])->name('legajos.entramados.problematica')->middleware('legajo.abierto')->whereNumber('legajo');
    });

    // ── REUNA: preparar el legajo y sus documentos para el registro provincial ──
    Route::middleware('rol:admin,coordinador,profesional,administrativo')->group(function () {
        Route::get('/legajos/{legajo}/reuna', [ReunaController::class, 'legajo'])
            ->name('legajos.reuna')->whereNumber('legajo');
        Route::get('/legajos/{legajo}/reuna/ficha', [ReunaController::class, 'ficha'])
            ->name('legajos.reuna.ficha')->whereNumber('legajo');
        Route::get('/legajos/{legajo}/reuna/paquete', [ReunaController::class, 'paquete'])
            ->name('legajos.reuna.paquete')->whereNumber('legajo');
        Route::get('/legajos/{legajo}/reuna/documentos/{tipo}/{id}', [ReunaController::class, 'documento'])
            ->name('legajos.reuna.documento')->whereNumber(['legajo', 'id'])
            ->whereIn('tipo', array_values(array_diff(array_keys(ReunaDocumentosService::TIPOS), ['legajo'])));
    });

    Route::middleware('rol:admin,administrativo')->group(function () {
        Route::get('/reuna/pendientes', [ReunaController::class, 'pendientes'])->name('reuna.pendientes');
        Route::get('/reuna/pendientes/paquete', [ReunaController::class, 'paquetePendientes'])->name('reuna.pendientes.paquete');
        Route::post('/reuna/cargas', [ReunaController::class, 'marcar'])->name('reuna.cargas.store');
        Route::delete('/reuna/cargas/{tipo}/{id}', [ReunaController::class, 'desmarcar'])
            ->name('reuna.cargas.destroy')->whereNumber('id')
            ->whereIn('tipo', array_keys(ReunaDocumentosService::TIPOS));
    });

    Route::middleware('rol:admin,coordinador')->group(function () {
        Route::post('/legajos/{legajo}/documentacion/cud', [CudController::class, 'store'])
            ->name('legajos.cud.store')->middleware('legajo.abierto')->whereNumber('legajo');
        Route::delete('/legajos/{legajo}/documentacion/cud/archivos/{cudArchivo}', [CudController::class, 'deleteFile'])
            ->name('legajos.cud.archivos.eliminar')->middleware('legajo.abierto')->whereNumber(['legajo', 'cudArchivo']);
    });

    Route::middleware('rol:admin,operador,consulta,oficios,coordinador,profesional,administrativo')->group(function () {
        Route::post('/legajos/{legajo}/cobertura-salud', [CoberturaSaludController::class, 'store'])
            ->name('legajos.cobertura.store')->middleware('legajo.abierto')->whereNumber('legajo');
        Route::get('/legajos/{legajo}/cobertura-salud/archivos/{archivo}', [CoberturaSaludController::class, 'download'])
            ->name('legajos.cobertura.archivos.descargar')->whereNumber(['legajo', 'archivo']);
    });

    Route::middleware('rol:admin,operador,coordinador,profesional,administrativo')->group(function () {
        Route::post('/legajos/{legajo}/auh/archivos', [AuhController::class, 'store'])
            ->name('legajos.auh.archivos.store')->middleware('legajo.abierto')->whereNumber('legajo');
        Route::post('/legajos/{legajo}/auh/planillas/{tipo}', [AuhController::class, 'generarPlanilla'])
            ->name('legajos.auh.planillas.generar')->middleware('legajo.abierto')->whereNumber('legajo')
            ->whereIn('tipo', array_keys(Auh::PLANILLAS));
        Route::post('/legajos/{legajo}/auh/planillas/{tipo}/firmar', [AuhController::class, 'firmarPlanilla'])
            ->name('legajos.auh.planillas.firmar')->middleware('legajo.abierto')->whereNumber('legajo')
            ->whereIn('tipo', array_keys(Auh::PLANILLAS));
        Route::delete('/legajos/{legajo}/auh/archivos/{auhArchivo}', [AuhController::class, 'destroy'])
            ->name('legajos.auh.archivos.eliminar')->middleware('legajo.abierto')->whereNumber(['legajo', 'auhArchivo']);
    });

    Route::middleware('rol:'.implode(',', Intervencion::ROLES_GESTION))->group(function () {
        Route::get('/legajos/{legajo}/intervenciones/create', [IntervencionController::class, 'create'])->name('legajos.intervenciones.create')->middleware('legajo.abierto')->whereNumber('legajo');
        Route::post('/legajos/{legajo}/intervenciones', [IntervencionController::class, 'store'])->name('legajos.intervenciones.store')->middleware('legajo.abierto')->whereNumber('legajo');
        Route::get('/legajos/{legajo}/intervenciones/{intervencion}/edit', [IntervencionController::class, 'edit'])->name('legajos.intervenciones.edit')->middleware('legajo.abierto')->whereNumber(['legajo', 'intervencion']);
        Route::put('/legajos/{legajo}/intervenciones/{intervencion}', [IntervencionController::class, 'update'])->name('legajos.intervenciones.update')->middleware('legajo.abierto')->whereNumber(['legajo', 'intervencion']);
        Route::post('/legajos/{legajo}/medidas-abrigo', [MedidaAbrigoController::class, 'store'])
            ->name('legajos.medidas-abrigo.store')->middleware('legajo.abierto')->whereNumber('legajo');
    });

    Route::middleware('rol:admin,coordinador,profesional,administrativo')->group(function () {
        Route::post('/legajos/{legajo}/vinculos', [GrupoFamiliarController::class, 'store'])
            ->name('legajos.vinculos.store')->middleware('legajo.abierto')->whereNumber('legajo');
        Route::patch('/legajos/{legajo}/vinculos/{vinculo}/familiar', [GrupoFamiliarController::class, 'actualizarFamiliar'])
            ->name('legajos.vinculos.familiar')->middleware('legajo.abierto')->whereNumber(['legajo', 'vinculo']);
        Route::delete('/legajos/{legajo}/vinculos/{vinculo}', [GrupoFamiliarController::class, 'destroy'])
            ->name('legajos.vinculos.destroy')->middleware('legajo.abierto')->whereNumber(['legajo', 'vinculo']);
    });

    Route::middleware('rol:admin,operador,oficios,coordinador,profesional,administrativo')->group(function () {
        Route::post('/legajos/{legajo}/derivaciones', [DerivacionCasoController::class, 'store'])
            ->name('legajos.derivaciones.store')->middleware('legajo.abierto')->whereNumber('legajo');
        Route::patch('/derivaciones/{derivacion}/aceptar', [DerivacionCasoController::class, 'aceptar'])
            ->name('derivaciones.aceptar')->whereNumber('derivacion');
        Route::patch('/derivaciones/{derivacion}/rechazar', [DerivacionCasoController::class, 'rechazar'])
            ->name('derivaciones.rechazar')->whereNumber('derivacion');
        Route::patch('/derivaciones/{derivacion}/valoracion', [DerivacionCasoController::class, 'valorar'])
            ->name('derivaciones.valorar')->whereNumber('derivacion')->middleware('rol:admin,coordinador');
        Route::patch('/derivaciones/{derivacion}/cancelar', [DerivacionCasoController::class, 'cancelar'])
            ->name('derivaciones.cancelar')->whereNumber('derivacion');
    });

    // ── Lectura: admin, operador y consulta ─────────────────────────────
    Route::middleware('rol:admin,operador,consulta,oficios,coordinador,profesional,administrativo')->group(function () {
        Route::get('/personas', fn () => redirect()->route('legajos.index'))->name('personas.index');
        Route::get('/personas/{persona}', function (Persona $persona) {
            $legajo = $persona->legajos()->latest('fecha_apertura')->first();

            abort_unless($legajo, 404);

            return redirect()->route('legajos.show', $legajo);
        })->name('personas.show')->whereNumber('persona');
        Route::get('/legajos', [LegajoController::class, 'index'])->name('legajos.index');
        Route::get('/mayores-18', [LegajoController::class, 'mayores18'])->name('mayores18.index');
        Route::get('/legajos/{legajo}/intervenciones', [LegajoController::class, 'intervenciones'])
            ->name('legajos.intervenciones.index')->whereNumber('legajo');
        Route::get('/legajos/{legajo}/estadisticas', [LegajoController::class, 'estadisticas'])
            ->name('legajos.estadisticas')->whereNumber('legajo');
        Route::get('/legajos/{legajo}/estadisticas/exportar', [LegajoController::class, 'exportarEstadisticas'])
            ->name('legajos.estadisticas.exportar')->whereNumber('legajo');
        Route::get('/legajos/{legajo}/documentacion', [CudController::class, 'show'])
            ->name('legajos.documentacion')->whereNumber('legajo');
        Route::get('/legajos/{legajo}/documentacion/cud/archivos/{cudArchivo}', [CudController::class, 'download'])
            ->name('legajos.cud.archivos.descargar')->whereNumber(['legajo', 'cudArchivo']);
        Route::get('/legajos/{legajo}/medidas-abrigo/actas/{acta}', [MedidaAbrigoController::class, 'download'])
            ->name('legajos.medidas-abrigo.actas.descargar')->whereNumber(['legajo', 'acta']);
        Route::get('/legajos/{legajo}/auh/archivos/{auhArchivo}', [AuhController::class, 'download'])
            ->name('legajos.auh.archivos.descargar')->whereNumber(['legajo', 'auhArchivo']);
        Route::get('/legajos/{legajo}', [LegajoController::class, 'show'])->name('legajos.show')->whereNumber('legajo');
        Route::get('/legajos/{legajo}/previsualizar-word', [LegajoController::class, 'previsualizarWord'])
            ->name('legajos.previsualizar-word')->whereNumber('legajo');
        Route::get('/legajos/{legajo}/exportar-word', [LegajoController::class, 'exportarWord'])
            ->name('legajos.exportar-word')->whereNumber('legajo');
        Route::get('/intervenciones/documentos/{documento}/descargar', [IntervencionController::class, 'descargarAdjunto'])
            ->name('intervenciones.documentos.descargar')->whereNumber('documento');
        Route::get('/legajos/{legajo}/intervenciones/{intervencion}/firma/{firma}/descargar', [IntervencionController::class, 'descargarFirma'])
            ->name('legajos.intervenciones.firma')->whereNumber(['legajo', 'intervencion']);

        // Endpoints livianos para los selects en cascada del formulario de persona
        Route::get('api/localidades', function (Request $request) {
            return Localidad::where('provincia_id', $request->query('provincia_id'))
                ->orderBy('nombre')
                ->get(['id', 'nombre']);
        })->name('api.localidades');

        Route::get('api/barrios', function (Request $request) {
            return Barrio::where('localidad_id', $request->query('localidad_id'))
                ->orderBy('nombre')
                ->get(['id', 'nombre']);
        })->name('api.barrios');
    });
});
