<?php

use App\Models\AuditoriaEvento;
use App\Models\Auh;
use App\Models\AuhArchivo;
use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\ReunaCarga;
use App\Models\TipoIntervencion;
use App\Models\User;
use App\Services\ConversorPdfService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    config(['services.reuna.pendientes_desde' => '2026-12-01']);

    DB::table('roles')->insert(collect([
        1 => 'admin', 2 => 'operador', 3 => 'consulta', 4 => 'coordinador',
        5 => 'profesional', 6 => 'administrativo', 7 => 'oficios',
    ])->map(fn (string $nombre, int $id) => ['id' => $id, 'nombre' => $nombre, 'descripcion' => $nombre, 'creado_en' => now()])->values()->all());

    $this->admin = User::factory()->create(['rol_id' => 1]);
    $this->administrativo = User::factory()->create(['rol_id' => 6]);
});

function localidadParaPendientes(): int
{
    $provincia = DB::table('provincias')->where('nombre', 'Buenos Aires')->value('id')
        ?? DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);

    return DB::table('localidades')->where('nombre', 'San Nicolás de los Arroyos')->value('id')
        ?? DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás de los Arroyos', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
}

function legajoPendiente(User $creador, string $creadoEn = '2026-12-05'): Legajo
{
    $persona = Persona::create([
        'nombre' => 'Sol',
        'apellido' => 'Ficticia',
        'dni' => (string) random_int(40000000, 49999999),
        'fecha_nacimiento' => '2013-05-05',
        'genero' => 'F',
        'localidad_id' => localidadParaPendientes(),
        'activo' => true,
    ]);
    $legajo = Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'PEN-'.uniqid(),
        'fecha_apertura' => $creadoEn,
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Escuela',
        'estado' => 'Abierto',
        'creado_por' => $creador->id,
    ]);
    $legajo->forceFill(['creado_en' => $creadoEn])->save();

    return $legajo;
}

function intervencionPendiente(Legajo $legajo, User $usuario, string $creadaEn = '2026-12-06'): Intervencion
{
    $intervencion = Intervencion::create([
        'legajo_id' => $legajo->id,
        'tipo_intervencion_id' => TipoIntervencion::firstOrCreate(['nombre' => 'Seguimiento'], ['activo' => true])->id,
        'profesional_id' => $usuario->id,
        'fecha_intervencion' => $creadaEn,
        'detalle' => 'Seguimiento de prueba.',
    ]);
    $intervencion->forceFill(['creado_en' => $creadaEn])->save();

    return $intervencion;
}

test('solo admin y administrativo entran a la bandeja', function (int $rol) {
    $usuario = User::factory()->create(['rol_id' => $rol]);

    $this->actingAs($usuario)->get(route('reuna.pendientes'))->assertForbidden();
    $this->actingAs($usuario)->post(route('reuna.cargas.store'), ['items' => [['tipo' => 'legajo', 'id' => 1]]])->assertForbidden();
})->with(['operador' => 2, 'consulta' => 3, 'coordinador' => 4, 'profesional' => 5, 'oficios' => 7]);

test('la bandeja muestra lo creado desde la fecha de corte', function () {
    $nuevo = legajoPendiente($this->admin, '2026-12-05');
    $viejo = legajoPendiente($this->admin, '2026-11-20');
    $intervencion = intervencionPendiente($nuevo, $this->admin);
    intervencionPendiente($viejo, $this->admin, '2026-11-21');

    $this->actingAs($this->administrativo)
        ->get(route('reuna.pendientes'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reuna/pendientes')
            ->where('items.data', fn ($items) => collect($items)->pluck('clave')->sort()->values()->all() === collect([
                "intervencion-{$intervencion->id}",
                "legajo-{$nuevo->id}",
            ])->sort()->values()->all())
            ->where('totalPendientes', 2));
});

test('marcar saca el elemento de pendientes y desmarcar lo devuelve, con auditoría', function () {
    $legajo = legajoPendiente($this->admin);
    $intervencion = intervencionPendiente($legajo, $this->admin);

    $this->actingAs($this->administrativo)
        ->post(route('reuna.cargas.store'), ['items' => [['tipo' => 'intervencion', 'id' => $intervencion->id]]])
        ->assertRedirect();

    expect(ReunaCarga::where('tipo', 'intervencion')->where('cargable_id', $intervencion->id)->first())
        ->legajo_id->toBe($legajo->id)
        ->cargado_por->toBe($this->administrativo->id);

    $this->actingAs($this->administrativo)
        ->get(route('reuna.pendientes'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data', fn ($items) => collect($items)->pluck('clave')->all() === ["legajo-{$legajo->id}"]));

    $this->actingAs($this->administrativo)
        ->get(route('reuna.pendientes', ['estado' => 'cargados']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data.0.clave', "intervencion-{$intervencion->id}")
            ->where('items.data.0.cargado_por', $this->administrativo->name));

    $this->actingAs($this->administrativo)
        ->delete(route('reuna.cargas.destroy', ['intervencion', $intervencion->id]))
        ->assertRedirect();

    expect(ReunaCarga::count())->toBe(0)
        ->and(AuditoriaEvento::where('evento', 'reuna.marcado')->count())->toBe(1)
        ->and(AuditoriaEvento::where('evento', 'reuna.desmarcado')->count())->toBe(1);
});

test('el marcado en lote rechaza tipos inválidos y más de 200 elementos', function () {
    $this->actingAs($this->admin)
        ->post(route('reuna.cargas.store'), ['items' => [['tipo' => 'ive', 'id' => 1]]])
        ->assertSessionHasErrors('items.0.tipo');

    $this->actingAs($this->admin)
        ->post(route('reuna.cargas.store'), ['items' => collect(range(1, 201))->map(fn ($id) => ['tipo' => 'legajo', 'id' => $id])->all()])
        ->assertSessionHasErrors('items');

    expect(ReunaCarga::count())->toBe(0);
});

test('marcar un elemento que no existe no crea marcas', function () {
    $this->actingAs($this->admin)
        ->post(route('reuna.cargas.store'), ['items' => [['tipo' => 'intervencion', 'id' => 999999]]])
        ->assertRedirect()
        ->assertSessionHas('status', fn ($mensaje) => str_contains($mensaje, 'No se encontró'));

    expect(ReunaCarga::count())->toBe(0);
});

test('un administrativo con secciones restringidas no ve ni marca lo que no le corresponde', function () {
    $restringido = User::factory()->create(['rol_id' => 6, 'secciones_legajo_visibles' => ['intervenciones']]);
    $legajo = legajoPendiente($this->admin);
    $intervencion = intervencionPendiente($legajo, $this->admin);
    $auh = Auh::factory()->create(['legajo_id' => $legajo->id, 'creado_por' => $this->admin->id, 'actualizado_por' => $this->admin->id]);
    $archivo = AuhArchivo::factory()->create(['auh_id' => $auh->id, 'subido_por' => $this->admin->id]);

    $this->actingAs($restringido)
        ->get(route('reuna.pendientes'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data', fn ($items) => collect($items)->pluck('clave')->all() === ["intervencion-{$intervencion->id}"]));

    $this->actingAs($restringido)
        ->post(route('reuna.cargas.store'), ['items' => [['tipo' => 'auh_archivo', 'id' => $archivo->id]]])
        ->assertRedirect();

    expect(ReunaCarga::count())->toBe(0);
});

test('los archivos inactivos o reemplazados no cuentan como pendientes', function () {
    $legajo = legajoPendiente($this->admin);
    ReunaCarga::factory()->create(['tipo' => 'legajo', 'cargable_id' => $legajo->id, 'legajo_id' => $legajo->id]);
    $auh = Auh::factory()->create(['legajo_id' => $legajo->id, 'creado_por' => $this->admin->id, 'actualizado_por' => $this->admin->id]);
    $activo = AuhArchivo::factory()->create(['auh_id' => $auh->id, 'subido_por' => $this->admin->id]);
    AuhArchivo::factory()->create(['auh_id' => $auh->id, 'subido_por' => $this->admin->id, 'activo' => false, 'reemplazado_en' => now()]);

    $this->actingAs($this->admin)
        ->get(route('reuna.pendientes'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.data', fn ($items) => collect($items)->pluck('clave')->all() === ["auh_archivo-{$activo->id}"])
            ->where('totalPendientes', 1));
});

test('la bandeja usa una cantidad fija de consultas sin importar cuántos legajos haya', function () {
    $contarConsultas = function () {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->admin->fresh())->get(route('reuna.pendientes'))->assertOk();
        $cantidad = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $cantidad;
    };

    foreach (range(1, 2) as $_) {
        intervencionPendiente(legajoPendiente($this->admin), $this->admin);
    }
    $conPocos = $contarConsultas();

    foreach (range(1, 18) as $_) {
        intervencionPendiente(legajoPendiente($this->admin), $this->admin);
    }
    $conMuchos = $contarConsultas();

    expect($conMuchos)->toBe($conPocos);
});

test('el paquete de la bandeja arma una carpeta por legajo', function () {
    $this->mock(ConversorPdfService::class, function ($mock) {
        $mock->shouldReceive('pdfDe')->andThrow(new RuntimeException('sin LibreOffice'));
    });
    $uno = legajoPendiente($this->admin);
    $dos = legajoPendiente($this->admin);
    $intervencion = intervencionPendiente($dos, $this->admin);

    $respuesta = $this->actingAs($this->administrativo)
        ->get(route('reuna.pendientes.paquete', ['items' => ["legajo-{$uno->id}", "intervencion-{$intervencion->id}"]]))
        ->assertOk();

    $zip = new ZipArchive;
    $zip->open($respuesta->baseResponse->getFile()->getPathname());
    $nombres = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i));
    $zip->close();

    expect($nombres->contains(fn ($nombre) => str_ends_with($nombre, '/00_Ficha_REUNA.docx')))->toBeTrue()
        ->and($nombres->contains(fn ($nombre) => str_contains($nombre, '/01_Intervenciones/')))->toBeTrue()
        ->and($nombres)->toContain('LEEME.txt');
});

test('la pantalla REUNA del legajo marca lo pendiente y cuenta los pendientes', function () {
    $legajo = legajoPendiente($this->admin, '2026-12-05');
    $nueva = intervencionPendiente($legajo, $this->admin, '2026-12-06');
    $vieja = intervencionPendiente($legajo, $this->admin, '2026-11-20');
    $cargada = intervencionPendiente($legajo, $this->admin, '2026-12-07');
    $this->actingAs($this->administrativo)
        ->post(route('reuna.cargas.store'), ['items' => [['tipo' => 'intervencion', 'id' => $cargada->id]]]);

    $this->actingAs($this->admin)
        ->get(route('legajos.reuna', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('legajos/reuna')
            ->where('legajo.pendiente', true)
            ->where('pendientes', 2)
            ->where('fechaCorte', '2026-12-01')
            ->where('documentos', function ($documentos) use ($nueva, $vieja, $cargada, $legajo) {
                $porClave = collect($documentos)->keyBy('clave');

                return $porClave["intervencion-{$nueva->id}"]['pendiente'] === true
                    && $porClave["intervencion-{$vieja->id}"]['pendiente'] === false
                    && $porClave["intervencion-{$cargada->id}"]['pendiente'] === false
                    && str_contains($porClave["intervencion-{$nueva->id}"]['ver_url'], 'ver=1')
                    && str_contains($porClave["intervencion-{$nueva->id}"]['ver_url'], "/legajos/{$legajo->id}/");
            }));
});

test('el legajo avisa cuántos elementos faltan cargar en REUNA', function () {
    $legajo = legajoPendiente($this->admin, '2026-12-05');
    intervencionPendiente($legajo, $this->admin, '2026-12-06');
    intervencionPendiente($legajo, $this->admin, '2026-11-20');

    $this->actingAs($this->admin)
        ->get(route('legajos.show', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('reunaPendientes', 2));
});

test('el aviso de REUNA no se calcula para quien no prepara legajos', function (int $rol) {
    $legajo = legajoPendiente($this->admin, '2026-12-05');
    intervencionPendiente($legajo, $this->admin, '2026-12-06');
    $usuario = User::factory()->create(['rol_id' => $rol]);

    $respuesta = $this->actingAs($usuario)->get(route('legajos.show', $legajo));

    if ($respuesta->status() === 200) {
        $respuesta->assertInertia(fn (Assert $page) => $page->where('reunaPendientes', 0));
    } else {
        $respuesta->assertForbidden();
    }
})->with(['operador' => 2, 'consulta' => 3, 'oficios' => 7]);

test('el aviso de REUNA no falla para quien no ve ningún tipo de documento', function () {
    $legajo = legajoPendiente($this->admin, '2026-12-05');
    intervencionPendiente($legajo, $this->admin, '2026-12-06');
    $profesional = User::factory()->create(['rol_id' => 5, 'secciones_legajo_visibles' => ['situacion']]);
    $legajo->update(['profesional_id' => $profesional->id]);

    $this->actingAs($profesional)
        ->get(route('legajos.show', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('reunaPendientes', 0));
});
