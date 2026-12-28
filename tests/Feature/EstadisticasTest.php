<?php

use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\MedidaAbrigo;
use App\Models\Persona;
use App\Models\Problematica;
use App\Models\SubProblematica;
use App\Models\TipoIntervencion;
use App\Models\User;
use App\Services\ConversorPdfService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 2, 'nombre' => 'operador', 'descripcion' => 'Carga y edición', 'creado_en' => now()],
        ['id' => 3, 'nombre' => 'consulta', 'descripcion' => 'Solo lectura', 'creado_en' => now()],
    ]);
});

function crearPersonaConLegajo(User $usuario): array
{
    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->insertGetId([
        'nombre' => 'San Nicolás de los Arroyos',
        'provincia_id' => $provincia,
        'codigo_postal' => 2900,
    ]);
    $persona = Persona::create([
        'nombre' => 'Ana',
        'apellido' => 'Prueba',
        'dni' => '30111222',
        'fecha_nacimiento' => '2010-01-01',
        'genero' => 'F',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);
    $legajo = Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'PRA-ANA-222',
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Prueba',
        'estado' => 'Abierto',
        'creado_por' => $usuario->id,
    ]);

    return [$persona, $legajo];
}

test('closing and reopening a legajo updates its closure date', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [, $legajo] = crearPersonaConLegajo($usuario);

    $this->actingAs($usuario)->patch(route('legajos.cerrar', $legajo), [
        'motivo_cierre' => 'Finalizó el acompañamiento por cumplimiento de objetivos.',
    ]);

    expect($legajo->fresh()->fecha_cierre?->toDateString())->toBe(today()->toDateString());
    expect($legajo->fresh()->motivo_cierre)->toBe('Finalizó el acompañamiento por cumplimiento de objetivos.')
        ->and($legajo->fresh()->cerrado_por)->toBe($usuario->id);

    $this->actingAs($usuario)->patch(route('legajos.reabrir', $legajo));

    expect($legajo->fresh()->fecha_cierre)->toBeNull()
        ->and($legajo->fresh()->motivo_cierre)->toBeNull()
        ->and($legajo->fresh()->cerrado_por)->toBeNull();
});

test('closing a legajo requires a reason', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [, $legajo] = crearPersonaConLegajo($usuario);

    $this->actingAs($usuario)
        ->patch(route('legajos.cerrar', $legajo), [])
        ->assertSessionHasErrors([
            'motivo_cierre' => 'Indicá el motivo por el que se cierra el legajo.',
        ]);

    expect($legajo->fresh()->estado)->toBe('Abierto')
        ->and($legajo->fresh()->fecha_cierre)->toBeNull();
});

test('statistics are role protected and expose the redesigned data contract', function () {
    $consulta = User::factory()->create(['rol_id' => 3]);
    crearPersonaConLegajo($consulta);

    $this->actingAs($consulta)
        ->get(route('estadisticas', ['preset' => 'hoy']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('estadisticas/index')
            ->has('kpis.personasAltas')
            ->has('kpis.aperturas')
            ->has('kpis.cierres')
            ->has('kpis.enSeguimiento')
            ->has('kpis.casosRiesgoCritico')
            ->has('kpis.casosSinAsignar')
            ->where('kpis.tareas', 0)
            ->where('kpis.agenda', 0)
            ->has('intervencionesPorTipo')
            ->where('mapaBarrios.disponible', false)
            ->has('mapaBarrios.barrios')
            ->has('zonasBarrio'));

    $this->actingAs($consulta)
        ->get(route('estadisticas.legajos', ['preset' => 'hoy']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('estadisticas/legajos')
            ->where('kpis.aperturas', 1)
            ->where('legajosPorEstado.abiertos', 1));

    $this->actingAs($consulta)
        ->get(route('estadisticas.exportar', ['preset' => 'hoy', 'formato' => 'csv']))
        ->assertDownload('estadisticas-'.today()->toDateString().'.csv');

    $sinRol = User::factory()->create(['rol_id' => null]);

    $this->actingAs($sinRol)->get(route('estadisticas'))->assertForbidden();
});

test('legajo statistics separate period flow from current caseload', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [$persona, $legajoAntiguo] = crearPersonaConLegajo($usuario);
    $legajoAntiguo->update([
        'fecha_apertura' => today()->subYears(2),
        'nivel_riesgo' => 'Critico',
    ]);
    Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'PRA-ANA-333',
        'fecha_apertura' => today()->subYear(),
        'fecha_cierre' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Prueba',
        'estado' => 'Cerrado',
        'creado_por' => $usuario->id,
    ]);

    $this->actingAs($usuario)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('kpis.aperturas', 0)
            ->where('kpis.cierres', 1)
            ->where('kpis.enSeguimiento', 1)
            ->where('kpis.casosRiesgoCritico', 1)
            ->where('legajosPorEstado.abiertos', 1)
            ->where('legajosPorEstado.cerrados', 1));
});

test('statistics can be filtered by barrio, which is also offered in the catalogs', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [$persona] = crearPersonaConLegajo($usuario);
    $centro = DB::table('barrios')->insertGetId(['nombre' => 'Centro', 'localidad_id' => $persona->localidad_id]);
    $norte = DB::table('barrios')->insertGetId(['nombre' => 'Norte', 'localidad_id' => $persona->localidad_id]);
    $persona->update(['barrio_id' => $centro]);

    $this->actingAs($usuario)
        ->get(route('estadisticas', ['preset' => 'hoy', 'barrio' => $centro]))
        ->assertInertia(fn ($page) => $page
            ->where('filtros.barrio', $centro)
            ->where('kpis.aperturas', 1)
            ->where('barrios.0.nombre', 'Centro')
            ->where('catalogos.barrios', fn ($barrios) => collect($barrios)->pluck('nombre')->all() === ['Centro', 'Norte']));

    $this->actingAs($usuario)
        ->get(route('estadisticas', ['preset' => 'hoy', 'barrio' => $norte]))
        ->assertInertia(fn ($page) => $page
            ->where('kpis.aperturas', 0)
            ->where('barrios', []));
});

test('statistics are exported to an Excel workbook with one sheet per section and the applied filters', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [, $legajo] = crearPersonaConLegajo($usuario);
    $problematica = Problematica::create(['nombre' => 'Violencia familiar']);
    $legajo->problematicas()->attach($problematica->id);

    $respuesta = $this->actingAs($usuario)
        ->get(route('estadisticas.exportar', ['preset' => 'hoy', 'problematica' => $problematica->id]))
        ->assertDownload('estadisticas-'.today()->toDateString().'.xlsx');

    $libro = IOFactory::load($respuesta->getFile()->getPathname());

    expect($libro->getSheetNames())->toBe(['Resumen', 'Evolución', 'Problemáticas', 'Subproblemáticas', 'Medidas de abrigo', 'Barrios', 'Intervenciones', 'Tareas', 'Agenda'])
        ->and(collect($libro->getSheetByName('Resumen')->toArray(null, true, false))->pluck(1, 0)->all())
        ->toMatchArray(['Problemática' => 'Violencia familiar', 'Aperturas de legajos en el período' => 1])
        ->and($libro->getSheetByName('Problemáticas')->toArray(null, true, false)[1])->toBe(['Violencia familiar', 1, 0, 1, 0, 0, 0])
        ->and($libro->getSheetByName('Problemáticas')->toArray(null, true, false)[2][0])->toBe('Total');
});

test('statistics break problematicas down by sub-problematica and can be filtered by one', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [$persona, $legajo] = crearPersonaConLegajo($usuario);
    $otroLegajo = $legajo->replicate()->fill(['numero_legajo' => 'PRA-ANA-777']);
    $otroLegajo->save();
    $abuso = Problematica::create(['nombre' => 'Abuso sexual']);
    $grooming = SubProblematica::create(['problematica_id' => $abuso->id, 'nombre' => 'Grooming o ciberacoso']);
    $extrafamiliar = SubProblematica::create(['problematica_id' => $abuso->id, 'nombre' => 'Extrafamiliar']);
    $legajo->asignarProblematica($abuso->id, $grooming->id);
    $otroLegajo->asignarProblematica($abuso->id, $extrafamiliar->id);

    $this->actingAs($usuario)
        ->get(route('estadisticas.problematicas', ['preset' => 'hoy']))
        ->assertInertia(fn ($page) => $page
            ->where('subProblematicas', fn ($subs) => collect($subs)->pluck('total', 'nombre')->sortKeys()->all() === ['Extrafamiliar' => 1, 'Grooming o ciberacoso' => 1])
            ->where('catalogos.subProblematicas', fn ($subs) => count($subs) === 2));

    $this->actingAs($usuario)
        ->get(route('estadisticas', ['preset' => 'hoy', 'sub_problematica' => $grooming->id]))
        ->assertInertia(fn ($page) => $page
            ->where('filtros.sub_problematica', $grooming->id)
            ->where('kpis.aperturas', 1));
});

test('statistics show shelter measures by location: institution and extended family', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [, $legajo] = crearPersonaConLegajo($usuario);
    $medida = fn (string $ubicacion, int $dias, $inicio) => MedidaAbrigo::create([
        'legajo_id' => $legajo->id,
        'ubicacion' => $ubicacion,
        'duracion_dias' => $dias,
        'fecha_inicio' => $inicio,
        'fecha_fin' => $inicio->copy()->addDays($dias),
    ]);
    $medida('institucion', 90, today());
    $medida('familia_ampliada', 45, today());
    $medida('familia_ampliada', 180, today()->subYear());

    $this->actingAs($usuario)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual']))
        ->assertInertia(fn ($page) => $page
            ->where('medidasAbrigo.vigentes', ['familia_ampliada' => 1, 'institucion' => 1])
            ->where('medidasAbrigo.iniciadas', ['familia_ampliada' => 1, 'institucion' => 1])
            ->where('medidasAbrigo.porDuracion', [['nombre' => '45 días', 'total' => 1], ['nombre' => '90 días', 'total' => 1]]));
});

test('problematicas count every legajo active in the period, open or closed, with their interventions and totals', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [$persona, $abierto] = crearPersonaConLegajo($usuario);
    $cerradoEnElPeriodo = $abierto->replicate()->fill([
        'numero_legajo' => 'PRA-ANA-901',
        'fecha_apertura' => today()->subYears(2),
        'fecha_cierre' => today(),
        'estado' => 'Cerrado',
    ]);
    $cerradoEnElPeriodo->save();
    $cerradoAntes = $abierto->replicate()->fill([
        'numero_legajo' => 'PRA-ANA-902',
        'fecha_apertura' => today()->subYears(2),
        'fecha_cierre' => today()->subYear(),
        'estado' => 'Cerrado',
    ]);
    $cerradoAntes->save();
    $abuso = Problematica::create(['nombre' => 'Abuso sexual']);
    foreach ([$abierto, $cerradoEnElPeriodo, $cerradoAntes] as $legajo) {
        $legajo->asignarProblematica($abuso->id);
    }
    $tipo = TipoIntervencion::create(['nombre' => 'Entrevista', 'activo' => true]);
    foreach ([$abierto, $abierto, $cerradoEnElPeriodo] as $legajo) {
        Intervencion::create([
            'legajo_id' => $legajo->id,
            'tipo_intervencion_id' => $tipo->id,
            'profesional_id' => $usuario->id,
            'fecha_intervencion' => today(),
            'hora_intervencion' => '10:00',
            'detalle' => 'Seguimiento.',
        ]);
    }

    $this->actingAs($usuario)
        ->get(route('estadisticas.problematicas', ['preset' => 'mes_actual']))
        ->assertInertia(fn ($page) => $page
            ->where('problematicas.0.nombre', 'Abuso sexual')
            ->where('problematicas.0.total', 2)
            ->where('problematicas.0.abiertos', 1)
            ->where('problematicas.0.cerrados', 1)
            ->where('problematicas.0.intervenciones', 3)
            ->where('problematicas.0.intervencionesAbiertos', 2)
            ->where('problematicas.0.intervencionesCerrados', 1)
            ->where('totalesProblematicas', [
                'legajos' => 2,
                'abiertos' => 1,
                'cerrados' => 1,
                'intervenciones' => 3,
                'intervencionesAbiertos' => 2,
                'intervencionesCerrados' => 1,
            ]));
});

test('legajo statistics separate minors from people over 18 and can be filtered by population', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [$menor, $legajoMenor] = crearPersonaConLegajo($usuario);
    $menor->update(['fecha_nacimiento' => today()->subYears(10)]);
    $adulta = $menor->replicate()->fill(['dni' => '30999888', 'fecha_nacimiento' => today()->subYears(19)]);
    $adulta->save();
    $legajoMenor->replicate()->fill(['persona_id' => $adulta->id, 'numero_legajo' => 'PRA-ANA-918', 'estado' => 'Cerrado', 'fecha_cierre' => today()])->save();
    $legajoMenor->replicate()->fill(['persona_id' => $adulta->id, 'numero_legajo' => 'PRA-ANA-919'])->save();

    $this->actingAs($usuario)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual']))
        ->assertInertia(fn ($page) => $page
            ->where('legajosPorPoblacion.menores', ['total' => 1, 'abiertos' => 1, 'cerrados' => 0])
            ->where('legajosPorPoblacion.mayores18', ['total' => 2, 'abiertos' => 1, 'cerrados' => 1]));

    $this->actingAs($usuario)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual', 'poblacion' => 'mayores18']))
        ->assertInertia(fn ($page) => $page
            ->where('filtros.poblacion', 'mayores18')
            ->where('kpis.aperturas', 2)
            ->where('legajosPorPoblacion.menores.total', 1));
});

test('selecting a problematica keeps the problematicas ranking unchanged', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [$persona, $legajo] = crearPersonaConLegajo($usuario);
    $otroLegajo = Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'PRA-ANA-444',
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Prueba',
        'estado' => 'Abierto',
        'creado_por' => $usuario->id,
    ]);
    $tercerLegajo = $otroLegajo->replicate()->fill(['numero_legajo' => 'PRA-ANA-555']);
    $tercerLegajo->save();
    $violencia = Problematica::create(['nombre' => 'Violencia']);
    $consumo = Problematica::create(['nombre' => 'Consumo']);
    $legajo->problematicas()->attach($violencia->id);
    $otroLegajo->problematicas()->attach($violencia->id);
    $tercerLegajo->problematicas()->attach($consumo->id);

    $this->actingAs($usuario)
        ->get(route('estadisticas.problematicas', ['preset' => 'mes_actual', 'problematica' => $consumo->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('problematicaSeleccionada.id', $consumo->id)
            ->where('problematicas', fn ($ranking) => collect($ranking)->firstWhere('id', $violencia->id)['total'] === 2));
});

test('a legajo has an independent statistics page', function () {
    $consulta = User::factory()->create(['rol_id' => 3]);
    [, $legajo] = crearPersonaConLegajo($consulta);

    $this->actingAs($consulta)
        ->get(route('legajos.estadisticas', $legajo))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('legajos/estadisticas')
            ->where('legajo.numero_legajo', 'PRA-ANA-222')
            ->has('estadisticas.actividad')
            ->has('estadisticas.circuito'));
});

test('statistics export only the chosen sections or a single table', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    crearPersonaConLegajo($usuario);

    $secciones = $this->actingAs($usuario)
        ->get(route('estadisticas.exportar', ['preset' => 'hoy', 'alcance' => 'secciones', 'secciones' => ['barrios', 'resumen']]))
        ->assertDownload('estadisticas-'.today()->toDateString().'-secciones.xlsx');

    expect(IOFactory::load($secciones->getFile()->getPathname())->getSheetNames())->toBe(['Resumen', 'Barrios']);

    $puntual = $this->actingAs($usuario)
        ->get(route('estadisticas.exportar', ['preset' => 'hoy', 'alcance' => 'puntual', 'tabla' => 'intervenciones.profesional']))
        ->assertDownload('estadisticas-'.today()->toDateString().'-intervenciones-profesional.xlsx');
    $hoja = IOFactory::load($puntual->getFile()->getPathname());

    expect($hoja->getSheetNames())->toBe(['Intervenciones'])
        ->and($hoja->getSheet(0)->toArray(null, true, false)[0])->toBe(['Profesional', 'Cantidad']);

    $this->actingAs($usuario)
        ->get(route('estadisticas.exportar', ['alcance' => 'puntual', 'tabla' => 'legajos.inexistente']))
        ->assertSessionHasErrors('tabla');

    $this->actingAs($usuario)
        ->get(route('estadisticas.exportar', ['alcance' => 'secciones']))
        ->assertSessionHasErrors('secciones');
});

test('statistics export to Word, and PDF falls back to Word when LibreOffice is missing', function () {
    Storage::fake('local');
    config(['services.libreoffice.binary' => '/ruta/inexistente/soffice']);
    $usuario = User::factory()->create(['rol_id' => 1]);
    crearPersonaConLegajo($usuario);

    $this->actingAs($usuario)
        ->get(route('estadisticas'))
        ->assertInertia(fn ($page) => $page
            ->where('exportacion.pdfDisponible', false)
            ->where('exportacion.secciones.0.id', 'resumen')
            ->where('exportacion.secciones.0.tablas.1.id', 'resumen.indicadores'));

    $word = $this->actingAs($usuario)
        ->get(route('estadisticas.exportar', ['preset' => 'hoy', 'formato' => 'docx', 'alcance' => 'secciones', 'secciones' => ['resumen']]))
        ->assertDownload('estadisticas-'.today()->toDateString().'-resumen.docx');
    $texto = collect(WordIOFactory::load($word->getFile()->getPathname())->getSections())
        ->flatMap(fn ($seccion) => $seccion->getElements())
        ->map(fn ($elemento) => method_exists($elemento, 'getText') ? $elemento->getText() : '')
        ->implode(' ');

    expect($texto)->toContain('Estadísticas PRODENYA')->toContain('Resumen');

    $this->actingAs($usuario)
        ->get(route('estadisticas.exportar', ['preset' => 'hoy', 'formato' => 'pdf']))
        ->assertDownload('estadisticas-'.today()->toDateString().'.docx')
        ->assertHeader('X-Prodenya-Formato', 'docx');
});

test('statistics export to PDF when the converter is available', function () {
    Storage::fake('local');
    $this->mock(ConversorPdfService::class, function ($mock): void {
        $mock->shouldReceive('disponible')->andReturnTrue();
        $mock->shouldReceive('pdfDe')->once()->andReturnUsing(function (string $rutaWord): string {
            $rutaPdf = ConversorPdfService::rutaPdf($rutaWord);
            Storage::disk('local')->put($rutaPdf, '%PDF-1.4 ficticio');

            return $rutaPdf;
        });
    });
    $usuario = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($usuario)
        ->get(route('estadisticas.exportar', ['preset' => 'hoy', 'formato' => 'pdf', 'alcance' => 'puntual', 'tabla' => 'barrios.legajos']))
        ->assertDownload('estadisticas-'.today()->toDateString().'-barrios-legajos.pdf');
});
