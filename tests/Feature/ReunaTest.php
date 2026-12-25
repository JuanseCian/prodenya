<?php

use App\Models\Acta;
use App\Models\AuditoriaEvento;
use App\Models\Auh;
use App\Models\AuhArchivo;
use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\MedidaAbrigo;
use App\Models\MedidaAbrigoActa;
use App\Models\Persona;
use App\Models\TipoIntervencion;
use App\Models\User;
use App\Services\ConversorPdfService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');

    DB::table('roles')->insert(collect([
        1 => 'admin', 2 => 'operador', 3 => 'consulta', 4 => 'coordinador',
        5 => 'profesional', 6 => 'administrativo', 7 => 'oficios',
    ])->map(fn (string $nombre, int $id) => ['id' => $id, 'nombre' => $nombre, 'descripcion' => $nombre, 'creado_en' => now()])->values()->all());

    $this->admin = User::factory()->create(['rol_id' => 1]);
});

/**
 * Simula LibreOffice: convierte cualquier Word a un PDF de prueba, o falla siempre.
 */
function simularConversor(bool $funciona): void
{
    test()->mock(ConversorPdfService::class, function ($mock) use ($funciona) {
        $mock->shouldReceive('disponible')->andReturn($funciona);

        if ($funciona) {
            $mock->shouldReceive('pdfDe')->andReturnUsing(function (string $ruta) {
                $pdf = preg_replace('/\.docx$/i', '', $ruta).'.pdf';
                Storage::disk('local')->put($pdf, '%PDF-1.4 prueba');

                return $pdf;
            });
        } else {
            $mock->shouldReceive('pdfDe')->andThrow(new RuntimeException('LibreOffice no disponible'));
        }
    });
}

function localidadParaReuna(): int
{
    $provincia = DB::table('provincias')->where('nombre', 'Buenos Aires')->value('id')
        ?? DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);

    return DB::table('localidades')->where('nombre', 'San Nicolás de los Arroyos')->value('id')
        ?? DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás de los Arroyos', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
}

function legajoParaReuna(User $creador, string $numero = 'RNA-001'): Legajo
{
    $persona = Persona::create([
        'nombre' => 'Luz',
        'apellido' => 'Inventada',
        'dni' => (string) random_int(40000000, 49999999),
        'fecha_nacimiento' => '2014-03-02',
        'genero' => 'F',
        'localidad_id' => localidadParaReuna(),
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => $numero,
        'fecha_apertura' => '2026-12-01',
        'nivel_riesgo' => 'Medio',
        'origen_derivacion' => 'Escuela',
        'estado' => 'Abierto',
        'creado_por' => $creador->id,
    ]);
}

function medidaConActa(Legajo $legajo, User $usuario, string $fecha = '2026-12-10'): MedidaAbrigoActa
{
    $medida = MedidaAbrigo::factory()->create(['legajo_id' => $legajo->id, 'creado_por' => $usuario->id, 'actualizado_por' => $usuario->id]);
    $ruta = "legajos/{$legajo->id}/medidas-abrigo/{$medida->id}/per.pdf";
    Storage::disk('local')->put($ruta, '%PDF-1.4 medida');

    $acta = MedidaAbrigoActa::factory()->create([
        'medida_abrigo_id' => $medida->id,
        'tipo' => 'per',
        'nombre_archivo' => 'per.pdf',
        'ruta_archivo' => $ruta,
        'subido_por' => $usuario->id,
    ]);
    $acta->forceFill(['creado_en' => $fecha])->save();

    return $acta;
}

function intervencionConActa(Legajo $legajo, User $usuario): Intervencion
{
    $tipo = TipoIntervencion::firstOrCreate(['nombre' => 'Entrevista'], ['activo' => true]);
    $intervencion = Intervencion::create([
        'legajo_id' => $legajo->id,
        'tipo_intervencion_id' => $tipo->id,
        'profesional_id' => $usuario->id,
        'fecha_intervencion' => '2026-12-15',
        'detalle' => 'Entrevista de prueba.',
    ]);
    $ruta = "actas/acta-{$intervencion->id}.docx";
    Storage::disk('local')->put($ruta, 'word de prueba');
    Acta::factory()->create([
        'legajo_id' => $legajo->id,
        'intervencion_id' => $intervencion->id,
        'ruta_archivo' => $ruta,
        'nombre_archivo' => 'acta.docx',
        'creado_por' => $usuario->id,
    ]);

    return $intervencion;
}

/**
 * @return list<string>
 */
function archivosDelZip(string $ruta): array
{
    $zip = new ZipArchive;
    $zip->open($ruta);
    $nombres = [];

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nombres[] = $zip->getNameIndex($i);
    }

    $zip->close();

    return $nombres;
}

test('la ficha de carga muestra solo las secciones que el usuario ve', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    $profesional = User::factory()->create(['rol_id' => 5, 'secciones_legajo_visibles' => ['intervenciones']]);

    $this->actingAs($this->admin)
        ->get(route('legajos.reuna', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('legajos/reuna')
            ->where('ficha', fn ($ficha) => collect($ficha)->pluck('clave')->contains('persona'))
            ->where('ficha', fn ($ficha) => collect($ficha)->firstWhere('clave', 'persona')['campos'][0]['valor'] === 'Inventada'));

    $this->actingAs($profesional)
        ->get(route('legajos.reuna', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ficha', fn ($ficha) => ! collect($ficha)->pluck('clave')->contains('persona'))
            ->where('legajo.persona', null)
            ->where('tipos', fn ($tipos) => collect($tipos)->pluck('valor')->all() === ['intervencion', 'adjunto_intervencion', 'acta']));
});

test('la ficha nunca incluye datos de Género ni de Entramados', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);

    $this->actingAs($this->admin)
        ->get(route('legajos.reuna', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('ficha', fn ($ficha) => ! str_contains(json_encode($ficha, JSON_UNESCAPED_UNICODE), 'Dirección de Género'))
            ->where('ficha', fn ($ficha) => collect($ficha)->pluck('clave')->intersect(['genero', 'entramados', 'penal'])->isEmpty()));
});

test('operador, consulta y oficios no pueden preparar legajos para REUNA', function (int $rol) {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    $usuario = User::factory()->create(['rol_id' => $rol]);

    $this->actingAs($usuario)->get(route('legajos.reuna', $legajo))->assertForbidden();
    $this->actingAs($usuario)->get(route('legajos.reuna.paquete', $legajo))->assertForbidden();
})->with(['operador' => 2, 'consulta' => 3, 'oficios' => 7]);

test('un documento se descarga con el nombre uniforme para REUNA y queda auditado', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    $acta = medidaConActa($legajo, $this->admin);

    $respuesta = $this->actingAs($this->admin)
        ->get(route('legajos.reuna.documento', [$legajo, 'medida_acta', $acta->id]))
        ->assertOk();

    expect($respuesta->headers->get('content-disposition'))->toContain('RNA-001_2026-12-10_MedidaDeAbrigo_per.pdf')
        ->and(AuditoriaEvento::where('evento', 'reuna.documento_descargado')->count())->toBe(1);
});

test('un acta en Word sale en PDF si LibreOffice funciona', function () {
    simularConversor(true);
    $legajo = legajoParaReuna($this->admin);
    $intervencion = intervencionConActa($legajo, $this->admin);

    $respuesta = $this->actingAs($this->admin)
        ->get(route('legajos.reuna.documento', [$legajo, 'intervencion', $intervencion->id]))
        ->assertOk();

    expect($respuesta->headers->get('content-disposition'))->toContain('.pdf')
        ->and($respuesta->headers->get('X-Reuna-Formato'))->toBeNull();
});

test('un acta en Word sale en Word con aviso si la conversión falla', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    $intervencion = intervencionConActa($legajo, $this->admin);

    $respuesta = $this->actingAs($this->admin)
        ->get(route('legajos.reuna.documento', [$legajo, 'intervencion', $intervencion->id]))
        ->assertOk();

    expect($respuesta->headers->get('content-disposition'))->toContain('.docx')
        ->and($respuesta->headers->get('X-Reuna-Formato'))->toBe('docx');
});

test('una intervención sin acta se entrega como ficha generada', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    $intervencion = Intervencion::create([
        'legajo_id' => $legajo->id,
        'tipo_intervencion_id' => TipoIntervencion::firstOrCreate(['nombre' => 'Llamado'], ['activo' => true])->id,
        'profesional_id' => $this->admin->id,
        'fecha_intervencion' => '2026-12-16',
        'detalle' => 'Llamado telefónico de seguimiento.',
    ]);

    $respuesta = $this->actingAs($this->admin)
        ->get(route('legajos.reuna.documento', [$legajo, 'intervencion', $intervencion->id]))
        ->assertOk();

    expect($respuesta->headers->get('content-disposition'))->toContain('RNA-001_2026-12-16_Intervencion_')
        ->and($respuesta->baseResponse->getFile()->getSize())->toBeGreaterThan(0);
});

test('un documento de otro legajo da 404 y una sección oculta da 403', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    $otro = legajoParaReuna($this->admin, 'RNA-002');
    $actaAjena = medidaConActa($otro, $this->admin);
    $profesional = User::factory()->create(['rol_id' => 5, 'secciones_legajo_visibles' => ['intervenciones']]);

    $this->actingAs($this->admin)
        ->get(route('legajos.reuna.documento', [$legajo, 'medida_acta', $actaAjena->id]))
        ->assertNotFound();

    $this->actingAs($profesional)
        ->get(route('legajos.reuna.documento', [$otro, 'medida_acta', $actaAjena->id]))
        ->assertForbidden();
});

test('el paquete trae la ficha, una carpeta por tipo y el LEEME', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    medidaConActa($legajo, $this->admin);
    intervencionConActa($legajo, $this->admin);

    $respuesta = $this->actingAs($this->admin)->get(route('legajos.reuna.paquete', $legajo))->assertOk();
    $archivos = archivosDelZip($respuesta->baseResponse->getFile()->getPathname());

    expect($archivos)->toContain('00_Ficha_REUNA.docx', 'LEEME.txt')
        ->and(collect($archivos)->contains(fn ($nombre) => str_starts_with($nombre, '03_Medidas_de_abrigo/')))->toBeTrue()
        ->and(collect($archivos)->contains(fn ($nombre) => str_starts_with($nombre, '01_Intervenciones/')))->toBeTrue()
        ->and(AuditoriaEvento::where('evento', 'reuna.paquete_descargado')->count())->toBe(1);
});

test('el paquete respeta las secciones visibles y el filtro de fechas', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    medidaConActa($legajo, $this->admin, '2026-11-01');
    medidaConActa($legajo, $this->admin, '2026-12-10');
    intervencionConActa($legajo, $this->admin);
    $profesional = User::factory()->create(['rol_id' => 5, 'secciones_legajo_visibles' => ['intervenciones']]);

    $soloIntervenciones = archivosDelZip($this->actingAs($profesional)
        ->get(route('legajos.reuna.paquete', $legajo))
        ->baseResponse->getFile()->getPathname());

    expect(collect($soloIntervenciones)->contains(fn ($nombre) => str_starts_with($nombre, '03_Medidas_de_abrigo/')))->toBeFalse();

    $diciembre = archivosDelZip($this->actingAs($this->admin)
        ->get(route('legajos.reuna.paquete', [$legajo, 'desde' => '2026-12-01', 'tipos' => ['medida_acta']]))
        ->baseResponse->getFile()->getPathname());

    expect(collect($diciembre)->filter(fn ($nombre) => str_starts_with($nombre, '03_Medidas_de_abrigo/')))->toHaveCount(1)
        ->and(collect($diciembre)->contains(fn ($nombre) => str_starts_with($nombre, '01_Intervenciones/')))->toBeFalse();
});

test('el paquete con más del máximo de documentos pide acotar', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    $auh = Auh::factory()->create(['legajo_id' => $legajo->id, 'creado_por' => $this->admin->id, 'actualizado_por' => $this->admin->id]);
    AuhArchivo::factory()->count(151)->create(['auh_id' => $auh->id, 'subido_por' => $this->admin->id]);

    $this->actingAs($this->admin)
        ->from(route('legajos.reuna', $legajo))
        ->get(route('legajos.reuna.paquete', $legajo))
        ->assertRedirect(route('legajos.reuna', $legajo))
        ->assertSessionHas('status', fn ($mensaje) => str_contains($mensaje, 'Acotá'));
});

test('un acta en PDF se puede ver en el navegador sin descargarla, y queda auditado', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    $acta = medidaConActa($legajo, $this->admin);

    $respuesta = $this->actingAs($this->admin)
        ->get(route('legajos.reuna.documento', [$legajo, 'medida_acta', $acta->id, 'ver' => 1]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($respuesta->headers->get('content-disposition'))->toStartWith('inline')
        ->and(AuditoriaEvento::where('evento', 'reuna.documento_previsualizado')->count())->toBe(1)
        ->and(AuditoriaEvento::where('evento', 'reuna.documento_descargado')->count())->toBe(0);
});

test('un acta en Word se ve como HTML con el texto escapado y sin scripts', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    $intervencion = intervencionConActa($legajo, $this->admin);
    $word = new PhpWord;
    $word->addSection()->addText('Acta de prueba <script>alert(1)</script>');
    $ruta = $intervencion->acta()->value('ruta_archivo');
    Settings::setOutputEscapingEnabled(true);
    WordIOFactory::createWriter($word, 'Word2007')->save(Storage::disk('local')->path($ruta));
    Settings::setOutputEscapingEnabled(false);

    $respuesta = $this->actingAs($this->admin)
        ->get(route('legajos.reuna.documento', [$legajo, 'intervencion', $intervencion->id, 'ver' => 1]))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8');

    expect($respuesta->getContent())->toContain('Acta de prueba &lt;script&gt;')
        ->not->toContain('<script>alert(1)</script>')
        ->and($respuesta->headers->get('Content-Security-Policy'))->toContain("default-src 'none'")->toContain('sandbox');
});

test('la vista previa de una ficha generada no deja archivos temporales', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    $intervencion = Intervencion::create([
        'legajo_id' => $legajo->id,
        'tipo_intervencion_id' => TipoIntervencion::firstOrCreate(['nombre' => 'Llamado'], ['activo' => true])->id,
        'profesional_id' => $this->admin->id,
        'fecha_intervencion' => '2026-12-16',
        'detalle' => 'Llamado telefónico de seguimiento.',
    ]);

    $this->actingAs($this->admin)
        ->get(route('legajos.reuna.documento', [$legajo, 'intervencion', $intervencion->id, 'ver' => 1]))
        ->assertOk()
        ->assertSee('Llamado telefónico de seguimiento.');

    $this->actingAs($this->admin)
        ->get(route('legajos.reuna.ficha', [$legajo, 'ver' => 1]))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertSee('Inventada');

    expect(Storage::disk('local')->files('reuna/tmp'))->toBe([])
        ->and(AuditoriaEvento::where('evento', 'reuna.ficha_previsualizada')->count())->toBe(1);
});

test('la vista previa respeta los mismos permisos que la descarga', function () {
    simularConversor(false);
    $legajo = legajoParaReuna($this->admin);
    $otro = legajoParaReuna($this->admin, 'RNA-002');
    $actaAjena = medidaConActa($otro, $this->admin);
    $profesional = User::factory()->create(['rol_id' => 5, 'secciones_legajo_visibles' => ['intervenciones']]);

    $this->actingAs($this->admin)
        ->get(route('legajos.reuna.documento', [$legajo, 'medida_acta', $actaAjena->id, 'ver' => 1]))
        ->assertNotFound();

    $this->actingAs($profesional)
        ->get(route('legajos.reuna.documento', [$otro, 'medida_acta', $actaAjena->id, 'ver' => 1]))
        ->assertForbidden();
});
