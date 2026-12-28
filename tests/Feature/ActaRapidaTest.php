<?php

use App\Models\Acta;
use App\Models\AuhArchivo;
use App\Models\Escuela;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\TipoVinculo;
use App\Models\User;
use App\Support\Vinculos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 3, 'nombre' => 'consulta', 'descripcion' => 'Solo lectura', 'creado_en' => now()],
        ['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()],
    ]);
    Storage::fake('local');
});

test('an initial acta can be saved without a legajo, signed on screen', function () {
    $profesional = User::factory()->create(['rol_id' => 5, 'name' => 'Lic. Paula Díaz']);

    $this->actingAs($profesional)
        ->post(route('actas.store', 'inicial'), conProfesional([
            'fecha' => '2026-11-20',
            'hora' => '10:30',
            'operador' => 'Lic. Paula Díaz',
            'compareciente_nombre' => 'Gómez & Hijos, Marta',
            'compareciente_dni' => '22333444',
            'nino_nombre' => 'Gómez, Luz',
            'relato' => "Se presenta por la situación escolar.\nSolicita acompañamiento.",
            'firmas' => [
                'compareciente' => ['nombre' => 'Marta Gómez', 'dibujo' => firmaActaDePrueba()],
                'equipo' => ['nombre' => 'Lic. Paula Díaz', 'dibujo' => firmaActaDePrueba()],
            ],
        ]))
        ->assertRedirect(route('actas.index'))
        ->assertSessionHasNoErrors();

    $acta = Acta::sole();
    [$xml, $imagenes] = documentoDeActa($acta);

    expect($acta->legajo_id)->toBeNull()
        ->and($acta->firmado)->toBeTrue()
        ->and($acta->titulo)->toBe('Gómez & Hijos, Marta')
        ->and($acta->datos)->not->toHaveKey('firmas')
        ->and($imagenes)->toBe(2)
        ->and($xml)
        ->toContain('a los 20 días del mes noviembre del año 2026 a las 10:30 HS')
        ->toContain('se hace presente el Sr./a Gómez &amp; Hijos, Marta, quien acredita su identidad con DNI 22333444')
        ->toContain('Se presenta por la situación escolar.</w:t><w:br/><w:t>Solicita acompañamiento.')
        ->toContain('Aclaración: Lic. Paula Díaz')
        ->not->toContain('${');

    $this->actingAs($profesional)
        ->get(route('actas.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('actas/index')
            ->has('sinLegajo', 1)
            ->where('sinLegajo.0.etiqueta', 'Acta inicial')
            ->where('sinLegajo.0.firmado', true));
});

test('every acta template generates a valid document without leftover fields', function (string $tipo) {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->post(route('actas.store', $tipo), conProfesional(['fecha' => '2026-11-20', 'compareciente_nombre' => 'Ruiz, Ana']))
        ->assertSessionHasNoErrors();

    [$xml] = documentoDeActa(Acta::sole());

    expect($xml)->not->toContain('${')
        ->and($xml)->toContain('……………………………');
})->with(['inicial', 'domiciliaria', 'telefonica', 'citacion', 'constancia']);

test('an unwritten story keeps the blank lines of the model; a written one replaces them', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)->post(route('actas.store', 'inicial'), conProfesional(['fecha' => '2026-11-20']))->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('actas.store', 'inicial'), conProfesional(['fecha' => '2026-11-20', 'relato' => 'Relato breve.', 'estrategias' => 'Seguimiento.']))->assertSessionHasNoErrors();

    [$vacia, $completa] = Acta::orderBy('id')->get()->map(fn (Acta $acta) => documentoDeActa($acta)[0])->all();

    expect(substr_count($vacia, '<w:p '))->toBeGreaterThan(substr_count($completa, '<w:p ') + 30)
        ->and($completa)->toContain('Relato breve.')
        ->toContain('Seguimiento.');
});

test('a draft can be downloaded without saving the acta', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->post(route('actas.borrador', 'citacion'), ['fecha' => '2026-11-20', 'citacion_dia' => '2026-11-24', 'citacion_horario' => '9 a 11 hs'])
        ->assertOk()
        ->assertDownload('citacion-borrador.docx');

    expect(Acta::count())->toBe(0);
});

test('people in the system can be found by DNI or name, with their legajo', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Marta', 'Gómez', '22333444');

    foreach (['22333', 'marta gómez', 'Gómez'] as $busqueda) {
        $this->actingAs($admin)
            ->getJson(route('actas.personas', ['q' => $busqueda]))
            ->assertOk()
            ->assertJsonPath('0.nombre', 'Gómez, Marta')
            ->assertJsonPath('0.legajo.numero_legajo', $legajo->numero_legajo);
    }

    $this->actingAs($admin)->getJson(route('actas.personas', ['q' => 'x']))->assertExactJson([]);
});

test('a signed AUH form linked later joins the legajo AUH without creating an intervention', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');

    $this->actingAs($admin)->post(route('actas.store', 'auh_declaracion_jurada'), [
        'responsable' => ['nombre' => 'Pérez, Ana', 'dni' => '22111222'],
        'firmas' => [
            'mds' => ['nombre' => 'Lic. Paula Díaz', 'dibujo' => firmaActaDePrueba()],
            'responsable' => ['dibujo' => firmaActaDePrueba()],
        ],
    ])->assertSessionHasNoErrors();

    $acta = Acta::sole();
    expect($acta->firmado)->toBeTrue()->and($acta->legajo_id)->toBeNull();

    $this->actingAs($admin)
        ->patch(route('actas.vincular', $acta), ['legajo_id' => $legajo->id])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $archivo = AuhArchivo::sole();

    expect($acta->fresh()->legajo_id)->toBe($legajo->id)
        ->and($acta->fresh()->intervencion_id)->toBeNull()
        ->and($archivo->tipo)->toBe('declaracion_jurada')
        ->and($archivo->firmado)->toBeTrue()
        ->and($archivo->auh->legajo_id)->toBe($legajo->id);
    Storage::disk('local')->assertExists($archivo->ruta_archivo);

    $this->actingAs($admin)
        ->patch(route('actas.vincular', $acta), ['legajo_id' => $legajo->id])
        ->assertSessionHasErrors(['legajo_id' => 'Esta acta ya está vinculada a ese legajo.']);
});

test('an AUH form already linked can be vinculated to a second legajo without duplicating the Acta row', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');
    $hermano = crearLegajoParaActa($admin, 'Ana', 'Pérez', '45111223');

    $this->actingAs($admin)->post(route('actas.store', 'auh_declaracion_jurada'), [
        'legajo_id' => $legajo->id,
        'responsable' => ['nombre' => 'Pérez, Ana'],
        'firmas' => [
            'mds' => ['nombre' => 'Lic. Paula Díaz', 'dibujo' => firmaActaDePrueba()],
            'responsable' => ['dibujo' => firmaActaDePrueba()],
        ],
    ])->assertSessionHasNoErrors();

    $acta = Acta::sole();

    $this->actingAs($admin)
        ->patch(route('actas.vincular', $acta), ['legajo_id' => $hermano->id])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Acta::count())->toBe(1)
        ->and($acta->estaVinculadaA($legajo->id))->toBeTrue()
        ->and($acta->estaVinculadaA($hermano->id))->toBeTrue()
        ->and(AuhArchivo::count())->toBe(2)
        ->and($hermano->auhActual()->first()->archivos()->where('tipo', 'declaracion_jurada')->count())->toBe(1);

    $this->actingAs($admin)
        ->patch(route('actas.vincular', $acta), ['legajo_id' => $hermano->id])
        ->assertSessionHasErrors(['legajo_id' => 'Esta acta ya está vinculada a ese legajo.']);
});

test('a signed quick acta already linked to a legajo can be vinculated to a second one, with its own signed copy and intervention', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');
    $hermano = crearLegajoParaActa($admin, 'Ana', 'Pérez', '45111223');

    $this->actingAs($admin)->post(route('actas.store', 'inicial'), conProfesional([
        'legajo_id' => $legajo->id,
        'fecha' => '2026-11-20',
        'compareciente_nombre' => 'Pérez, Marta',
        'relato' => 'Visita conjunta por ambos hermanos.',
        'firmas' => [
            'compareciente' => ['nombre' => 'Marta Pérez', 'dibujo' => firmaActaDePrueba()],
            'equipo' => ['nombre' => 'Lic. Paula Díaz', 'dibujo' => firmaActaDePrueba()],
        ],
    ]))->assertSessionHasNoErrors();

    $original = Acta::sole();

    $this->actingAs($admin)
        ->patch(route('actas.vincular', $original), ['legajo_id' => $hermano->id])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Acta::count())->toBe(2);

    $copia = Acta::where('id', '!=', $original->id)->sole();
    [$xmlCopia, $imagenesCopia] = documentoDeActa($copia);

    expect($copia->legajo_id)->toBe($hermano->id)
        ->and($copia->firmado)->toBeTrue()
        ->and($imagenesCopia)->toBe(2)
        ->and($xmlCopia)->toContain('Visita conjunta por ambos hermanos.')
        ->and($copia->intervencion)->not->toBeNull()
        ->and($copia->intervencion->legajo_id)->toBe($hermano->id)
        ->and($copia->intervencion->intervencion_origen_id)->toBe($original->intervencion_id)
        ->and($copia->intervencion->grupo_copia_id)->not->toBeNull()
        ->and($original->fresh()->intervencion->grupo_copia_id)->toBe($copia->intervencion->grupo_copia_id);

    $this->actingAs($admin)
        ->get(route('actas.vista', $original))
        ->assertInertia(fn (Assert $page) => $page
            ->where('acta.legajos_adicionales.0.legajo.numero_legajo', $hermano->numero_legajo)
            ->where('acta.legajos_adicionales.0.vista_url', route('actas.vista', $copia)));

    $this->actingAs($admin)
        ->get(route('legajos.show', $hermano))
        ->assertInertia(fn (Assert $page) => $page
            ->where('intervenciones.0.acta.etiqueta', 'Acta inicial'));
});

test('a new quick acta can be saved in several legajos at once, each with its own signed copy and intervention', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');
    $hermana = crearLegajoParaActa($admin, 'Ana', 'Pérez', '45111223');
    $hermano = crearLegajoParaActa($admin, 'Leo', 'Pérez', '45111224');

    $this->actingAs($admin)->post(route('actas.store', 'inicial'), conProfesional([
        'legajo_id' => $legajo->id,
        'legajos_adicionales' => [$hermana->id, $hermano->id, $legajo->id],
        'fecha' => '2026-11-20',
        'compareciente_nombre' => 'Pérez, Marta',
        'relato' => 'Visita conjunta por los tres hermanos.',
        'firmas' => [
            'compareciente' => ['nombre' => 'Marta Pérez', 'dibujo' => firmaActaDePrueba()],
            'equipo' => ['nombre' => 'Lic. Paula Díaz', 'dibujo' => firmaActaDePrueba()],
        ],
    ]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', fn (string $status): bool => str_contains($status, "los legajos {$legajo->numero_legajo}, {$hermana->numero_legajo} y {$hermano->numero_legajo}"));

    expect(Acta::count())->toBe(3)
        ->and(Acta::pluck('legajo_id')->sort()->values()->all())->toBe([$legajo->id, $hermana->id, $hermano->id]);

    foreach ([$hermana, $hermano] as $adicional) {
        $copia = Acta::where('legajo_id', $adicional->id)->sole();

        expect($copia->firmado)->toBeTrue()
            ->and(documentoDeActa($copia)[1])->toBe(2)
            ->and($copia->intervencion->legajo_id)->toBe($adicional->id);
    }
});

test('a new AUH form can be saved in several legajos without duplicating the Acta row', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');
    $hermano = crearLegajoParaActa($admin, 'Ana', 'Pérez', '45111223');

    $this->actingAs($admin)->post(route('actas.store', 'auh_declaracion_jurada'), [
        'legajo_id' => $legajo->id,
        'legajos_adicionales' => [$hermano->id],
        'responsable' => ['nombre' => 'Pérez, Ana'],
        'firmas' => [
            'mds' => ['nombre' => 'Lic. Paula Díaz', 'dibujo' => firmaActaDePrueba()],
            'responsable' => ['dibujo' => firmaActaDePrueba()],
        ],
    ])->assertSessionHasNoErrors();

    $acta = Acta::sole();

    expect($acta->estaVinculadaA($legajo->id))->toBeTrue()
        ->and($acta->estaVinculadaA($hermano->id))->toBeTrue()
        ->and(AuhArchivo::count())->toBe(2);
});

test('the PER actas have their own section right after AUH', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->get(route('actas.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('actas/index')
            ->where('tipos', function ($tipos) {
                $secciones = collect($tipos)->mapWithKeys(fn ($seccion) => [
                    $seccion['grupo'] => collect($seccion['tipos'])->pluck('tipo')->all(),
                ]);

                return $secciones->keys()->all() === ['Actas', 'Notas', 'AUH', 'Medidas de abrigo']
                    && $secciones['AUH'] === ['auh_nota_elevacion', 'auh_declaracion_jurada', 'auh_informe_relacion']
                    && $secciones['Medidas de abrigo'] === ['auh_per_inicial', 'auh_per_final', 'auh_per_adoptabilidad'];
            }));

    expect(Acta::etiquetaDe('auh_per_inicial'))->toBe('Medidas de abrigo · PER inicial')
        ->and(Acta::etiquetaDe('auh_nota_elevacion'))->toBe('AUH · Nota de elevación');
});

test('the initial PER is offered among the protection measure quick actas and is titled after the child', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');

    $this->actingAs($admin)
        ->get(route('actas.create', ['auh_per_inicial', 'legajo' => $legajo->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('actas/create')
            ->where('grupo', 'Medidas de abrigo')
            ->where('tipoAuh', 'per_inicial')
            ->where('datos.per_documentacion', [''])
            ->where('datos.per_instituciones', ['']));

    $this->actingAs($admin)->post(route('actas.store', 'auh_per_inicial'), [
        'legajo_id' => $legajo->id,
        'nino_nombre' => 'Pérez, Luz',
        'responsable' => ['nombre' => 'Pérez, Ana'],
        'per_conclusion_diagnostica' => 'Se requiere una medida de abrigo.',
        'per_sujetos' => ['Pérez, Ana'],
        'firmas' => [
            'coordinador' => ['nombre' => 'Lic. Coordinación', 'dibujo' => firmaActaDePrueba()],
            'profesional' => ['nombre' => 'Lic. Equipo', 'dibujo' => firmaActaDePrueba()],
        ],
    ])->assertSessionHasNoErrors();

    $acta = Acta::sole();

    expect($acta->titulo)->toBe('Pérez, Luz')
        ->and($acta->datos['per_sujetos'])->toBe(['Pérez, Ana'])
        ->and(AuhArchivo::sole()->tipo)->toBe('per_inicial');
});

test('files attached to an initial PER without legajo reach the legajo AUH once it is linked', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');

    $this->actingAs($admin)->post(route('actas.store', 'auh_per_inicial'), [
        'per_documentacion' => ['DNI'],
        'per_archivos' => [UploadedFile::fake()->create('dni.docx', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')],
    ])->assertSessionHasNoErrors();

    $acta = Acta::sole();

    expect($acta->datos['per_adjuntos'])->toHaveCount(1)
        ->and($acta->datos['per_adjuntos'][0]['documento'])->toBe('DNI')
        ->and(AuhArchivo::count())->toBe(0);
    Storage::disk('local')->assertExists($acta->datos['per_adjuntos'][0]['ruta']);

    $this->actingAs($admin)
        ->patch(route('actas.vincular', $acta), ['legajo_id' => $legajo->id])
        ->assertSessionHasNoErrors();

    $archivo = AuhArchivo::sole();

    expect($archivo->tipo)->toBe('otra')
        ->and($archivo->descripcion)->toBe('PER inicial · DNI')
        ->and($archivo->nombre_archivo)->toBe('dni.docx')
        ->and($archivo->auh->legajo_id)->toBe($legajo->id);
    Storage::disk('local')->assertExists($archivo->ruta_archivo);
});

test('the final PER is offered among the protection measure quick actas and is titled after the child', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');

    $this->actingAs($admin)
        ->get(route('actas.create', ['auh_per_final', 'legajo' => $legajo->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tipoAuh', 'per_final')
            ->where('datos.per_final_guarda', ''));

    $this->actingAs($admin)->post(route('actas.store', 'auh_per_final'), [
        'legajo_id' => $legajo->id,
        'nino_nombre' => 'Pérez, Luz',
        'responsable' => ['nombre' => 'Pérez, Ana'],
        'per_final_guarda' => 'Pérez, Ana',
    ])->assertSessionHasNoErrors();

    expect(Acta::sole()->titulo)->toBe('Pérez, Luz')
        ->and(Acta::sole()->datos['per_final_guarda'])->toBe('Pérez, Ana');
});

test('the adoptability PER can be saved as an AUH quick acta titled after the child', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');

    $this->actingAs($admin)->post(route('actas.store', 'auh_per_adoptabilidad'), [
        'legajo_id' => $legajo->id,
        'nino_nombre' => 'Pérez, Luz',
        'responsable' => ['nombre' => 'Pérez, Ana'],
        'per_adop_irreversibilidad' => 'La situación es irreversible.',
    ])->assertSessionHasNoErrors();

    expect(Acta::sole()->titulo)->toBe('Pérez, Luz')
        ->and(Acta::sole()->datos['per_adop_irreversibilidad'])->toBe('La situación es irreversible.');
});

test('the additional legajos of a quick acta must exist', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->post(route('actas.store', 'inicial'), conProfesional(['legajos_adicionales' => [999999]]))
        ->assertSessionHasErrors(['legajos_adicionales.0' => 'Uno de los legajos elegidos no existe.']);

    expect(Acta::count())->toBe(0);
});

test('an unsigned AUH form is linked but does not count as signed in the legajo AUH', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');

    $this->actingAs($admin)->post(route('actas.store', 'auh_nota_elevacion'), [
        'legajo_id' => $legajo->id,
        'responsable' => ['nombre' => 'Pérez, Ana'],
    ])->assertSessionHasNoErrors();

    expect(Acta::sole()->legajo_id)->toBe($legajo->id)
        ->and(AuhArchivo::count())->toBe(0);
});

test('a drawn signature needs a clarification and must be a real image', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->post(route('actas.store', 'domiciliaria'), conProfesional([
            'firmas' => [
                'entrevistado' => ['nombre' => '', 'dibujo' => firmaActaDePrueba()],
                'autoridad' => ['nombre' => 'Lic. Díaz', 'dibujo' => 'data:image/png;base64,'.base64_encode('texto')],
            ],
        ]))
        ->assertSessionHasErrors([
            'firmas.entrevistado.nombre' => 'Ingresá la aclaración de: Entrevistado/a.',
            'firmas.autoridad.dibujo' => 'La firma de Autoridad del Servicio no es válida.',
        ]);

    expect(Acta::count())->toBe(0);
});

test('read-only users cannot use quick actas', function () {
    $consulta = User::factory()->create(['rol_id' => 3]);

    $this->actingAs($consulta)->get(route('actas.index'))->assertForbidden();
    $this->actingAs($consulta)->post(route('actas.store', 'inicial'), conProfesional([]))->assertForbidden();
});

test('opening a new acta from a legajo pre-fills the child and the legajo', function () {
    $admin = User::factory()->create(['rol_id' => 1, 'name' => 'Lic. Paula Díaz']);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');

    $this->actingAs($admin)
        ->get(route('actas.create', ['tipo' => 'inicial', 'legajo' => $legajo->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('actas/create')
            ->where('legajo.numero_legajo', $legajo->numero_legajo)
            ->where('datos.nino_nombre', 'Pérez, Luz')
            ->where('datos.nino_dni', '45111222')
            ->where('datos.operador', 'Lic. Paula Díaz')
            ->where('firmantes', ['compareciente' => 'Compareciente', 'equipo' => 'Equipo técnico']));
});

test('an acta saved with a legajo is registered as an intervention of that legajo', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');

    $this->actingAs($admin)
        ->post(route('actas.store', 'telefonica'), conProfesional(['legajo_id' => $legajo->id, 'compareciente_nombre' => 'Pérez, Ana', 'relato' => 'Llamado de seguimiento.']))
        ->assertSessionHasNoErrors();

    $acta = Acta::sole();

    expect($acta->intervencion)->not->toBeNull()
        ->and($acta->intervencion->legajo_id)->toBe($legajo->id)
        ->and($acta->intervencion->tipo->nombre)->toBe('Acta telefónica')
        ->and($acta->intervencion->detalle)->toBe('Llamado de seguimiento.');

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('intervenciones.0.acta.etiqueta', 'Acta telefónica')
            ->missing('actas')
            ->missing('tiposActa'));
});

test('a quick acta linked to a legajo has a complete read-only view from the legajo and edit screens', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');

    $this->actingAs($admin)
        ->post(route('actas.store', 'inicial'), conProfesional([
            'fecha' => '2026-11-20',
            'compareciente_nombre' => 'Gómez, Marta',
            'compareciente_dni' => '22333444',
            'nino_nombre' => 'Gómez, Luz',
            'relato' => 'Solicita orientación.',
        ]))
        ->assertSessionHasNoErrors();

    $acta = Acta::sole();

    $this->actingAs($admin)
        ->patch(route('actas.vincular', $acta), ['legajo_id' => $legajo->id])
        ->assertSessionHasNoErrors();

    $intervencion = $acta->fresh()->intervencion;

    $this->actingAs($admin)
        ->get(route('actas.vista', $acta))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('actas/vista')
            ->where('acta.titulo', 'Gómez, Marta')
            ->where('acta.secciones.1.titulo', 'Compareciente')
            ->where('acta.secciones.1.campos.1', ['label' => 'DNI', 'valor' => '22333444'])
            ->where('acta.secciones.3.campos.0.valor', 'Solicita orientación.'));

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('intervenciones.0.acta.vista_url', route('actas.vista', $acta)));

    $this->actingAs($admin)
        ->get(route('legajos.intervenciones.edit', [$legajo, $intervencion]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('acta.vista_url', route('actas.vista', $acta)));
});

test('the home no longer shows the quick acta shortcut', function () {
    $this->actingAs(User::factory()->create(['rol_id' => 5]))
        ->get(route('home'))
        ->assertOk()
        ->assertDontSee('id="home-quick-acta-orbital"', false)
        ->assertDontSee('Ver actas');
});

test('the unlinked actas section lists only actas without legajo, with their readable content', function () {
    $admin = User::factory()->create(['rol_id' => 1, 'name' => 'Lic. Paula Díaz']);
    $legajo = crearLegajoParaActa($admin, 'Luz', 'Pérez', '45111222');

    $this->actingAs($admin)->post(route('actas.store', 'inicial'), conProfesional([
        'fecha' => '2026-11-20',
        'compareciente_nombre' => 'Gómez, Marta',
        'compareciente_dni' => '22333444',
        'nino_nombre' => 'Gómez, Luz',
        'relato' => 'Solicita orientación.',
    ]))->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('actas.store', 'citacion'), conProfesional(['compareciente_nombre' => 'Ruiz, Ana']))->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('actas.store', 'telefonica'), conProfesional(['legajo_id' => $legajo->id]))->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->get(route('actas.pendientes'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('actas/pendientes')
            ->where('total', 2)
            ->has('actas.data', 2)
            ->where('actas.data.1.titulo', 'Gómez, Marta')
            ->where('actas.data.1.secciones.0.titulo', 'Datos')
            ->where('actas.data.1.secciones.0.campos.0', ['label' => 'Fecha', 'valor' => '20/11/2026'])
            ->where('actas.data.1.secciones.1.titulo', 'Compareciente')
            ->where('actas.data.1.secciones.1.campos', [
                ['label' => 'Nombre', 'valor' => 'Gómez, Marta'],
                ['label' => 'DNI', 'valor' => '22333444'],
            ])
            ->where('actas.data.1.secciones.3', [
                'titulo' => 'Manifestación / relato',
                'campos' => [['label' => 'Manifestación / relato', 'valor' => 'Solicita orientación.']],
                'texto' => true,
            ]));

    $this->actingAs($admin)
        ->get(route('actas.index'))
        ->assertInertia(fn (Assert $page) => $page->where('sinLegajoTotal', 2));
});

test('unlinked actas can be filtered by name, DNI and type', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)->post(route('actas.store', 'inicial'), conProfesional(['compareciente_nombre' => 'Gómez, Marta', 'compareciente_dni' => '22333444']));
    $this->actingAs($admin)->post(route('actas.store', 'citacion'), conProfesional(['compareciente_nombre' => 'Ruiz, Ana', 'compareciente_dni' => '30999888']));

    $titulos = fn (array $consulta) => collect(
        $this->actingAs($admin)->get(route('actas.pendientes', $consulta))->viewData('page')['props']['actas']['data']
    )->pluck('titulo')->all();

    expect($titulos(['buscar' => 'Ruiz']))->toBe(['Ruiz, Ana'])
        ->and($titulos(['buscar' => '22.333']))->toBe(['Gómez, Marta'])
        ->and($titulos(['tipo' => 'citacion']))->toBe(['Ruiz, Ana'])
        ->and($titulos(['tipo' => 'no-existe']))->toHaveCount(2);
});

test('the actas menu entry is shared only with roles that can use actas', function () {
    $this->actingAs(User::factory()->create(['rol_id' => 5]))
        ->get(route('actas.pendientes'))
        ->assertInertia(fn (Assert $page) => $page->where('can.accessActas', true));

    $this->actingAs(User::factory()->create(['rol_id' => 3]))
        ->get(route('actas.pendientes'))
        ->assertForbidden();
});

test('actas pages use the frontend layout with Actas marked in its menu', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    foreach ([route('actas.index'), route('actas.pendientes'), route('actas.create', 'inicial')] as $url) {
        $this->actingAs($admin)
            ->get($url)
            ->assertOk()
            ->assertSee('id="site-shell"', false)
            ->assertSee('<a href="'.route('actas.index').'" class="site-sidebar-link is-active"', false);
    }
});

test('the barrio and school of an acta must be selected from loaded catalogs', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $sanNicolas = DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás de los Arroyos', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
    $otra = DB::table('localidades')->insertGetId(['nombre' => 'Ramallo', 'provincia_id' => $provincia, 'codigo_postal' => 2915]);
    DB::table('barrios')->insert([
        ['nombre' => 'Centro', 'localidad_id' => $sanNicolas],
        ['nombre' => 'Villa Pulmón', 'localidad_id' => $sanNicolas],
        ['nombre' => 'Barrio de Ramallo', 'localidad_id' => $otra],
    ]);
    Escuela::factory()->create(['nombre' => 'Escuela Activa']);
    Escuela::factory()->create(['nombre' => 'Escuela Inactiva', 'activo' => false]);

    $this->actingAs($admin)
        ->get(route('actas.create', 'inicial'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('barrios', ['Centro', 'Villa Pulmón'])
            ->where('escuelas', ['Escuela Activa', 'Escuela Inactiva']));

    foreach (['Centrito', 'Barrio de Ramallo'] as $invalido) {
        $this->actingAs($admin)
            ->post(route('actas.store', 'inicial'), conProfesional(['compareciente_barrio' => $invalido]))
            ->assertSessionHasErrors(['compareciente_barrio' => 'Elegí un barrio de la lista.']);
    }

    $this->actingAs($admin)
        ->post(route('actas.store', 'inicial'), conProfesional(['nino_escuela' => 'Escuela Inventada']))
        ->assertSessionHasErrors(['nino_escuela' => 'Elegí una escuela de la lista.']);

    $this->actingAs($admin)
        ->post(route('actas.store', 'auh_informe_relacion'), ['responsable' => ['barrio' => 'Inventado']])
        ->assertSessionHasErrors(['responsable.barrio' => 'Elegí un barrio de la lista.']);

    $this->actingAs($admin)
        ->post(route('actas.store', 'inicial'), conProfesional(['compareciente_barrio' => 'Villa Pulmón']))
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('actas.store', 'inicial'), conProfesional(['nino_escuela' => 'Escuela Inactiva']))
        ->assertSessionHasNoErrors();

    expect(Acta::query()->oldest('id')->firstOrFail()->datos['compareciente_barrio'])->toBe('Villa Pulmón')
        ->and(Acta::query()->latest('id')->firstOrFail()->datos['nino_escuela'])->toBe('Escuela Inactiva');
});

/**
 * Agrega el profesional responsable, obligatorio al guardar un acta que no es de AUH.
 *
 * @param  array<string, mixed>  $datos
 * @return array<string, mixed>
 */
function conProfesional(array $datos, ?string $nombre = null): array
{
    $profesional = $nombre
        ? User::query()->where('name', $nombre)->where('rol_id', 5)->first() ?? User::factory()->create(['rol_id' => 5, 'name' => $nombre])
        : User::query()->profesionalesActivos()->first() ?? User::factory()->create(['rol_id' => 5]);

    return $datos + ['profesional_id' => $profesional->id];
}

function crearLegajoParaActa(User $usuario, string $nombre, string $apellido, string $dni): Legajo
{
    $provincia = DB::table('provincias')->where('nombre', 'Buenos Aires')->value('id')
        ?? DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->where('nombre', 'San Nicolás')->value('id')
        ?? DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
    $persona = Persona::create([
        'nombre' => $nombre,
        'apellido' => $apellido,
        'dni' => $dni,
        'fecha_nacimiento' => '2014-01-01',
        'genero' => 'F',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'ACT-'.uniqid(),
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Escuela',
        'estado' => 'Abierto',
        'creado_por' => $usuario->id,
    ]);
}

/**
 * @return array{0: string, 1: int}
 */
function documentoDeActa(Acta $acta): array
{
    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($acta->ruta_archivo));
    $xml = (string) $zip->getFromName('word/document.xml');
    $imagenes = collect(range(0, $zip->numFiles - 1))
        ->filter(fn (int $i) => str_starts_with((string) $zip->getNameIndex($i), 'word/media/') && str_ends_with((string) $zip->getNameIndex($i), '.png'))
        ->count();
    $zip->close();

    expect(simplexml_load_string($xml))->not->toBeFalse('El acta generada no es un XML válido.');

    return [$xml, $imagenes];
}

function firmaActaDePrueba(): string
{
    $imagen = imagecreatetruecolor(320, 80);
    imagefill($imagen, 0, 0, imagecolorallocate($imagen, 255, 255, 255));
    imageline($imagen, 10, 60, 300, 20, imagecolorallocate($imagen, 44, 74, 94));
    ob_start();
    imagepng($imagen);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

test('the phone acta is signed by the responsible operator and the signature goes into the document', function () {
    $admin = User::factory()->create(['rol_id' => 1, 'name' => 'Operadora Ficticia']);

    $this->actingAs($admin)
        ->post(route('actas.store', 'telefonica'), conProfesional([
            'fecha' => '2026-12-20',
            'hora' => '10:30',
            'compareciente_nombre' => 'Pérez, Ana',
            'relato' => "Llamado de seguimiento.\nSe acuerda una entrevista.",
            'firmas' => ['equipo' => ['nombre' => 'Operadora Ficticia', 'dibujo' => firmaActaDePrueba()]],
        ], 'Operadora Ficticia'))
        ->assertSessionHasNoErrors();

    $acta = Acta::sole();
    [$xml, $imagenes] = documentoDeActa($acta);

    expect(Acta::firmantesDe('telefonica'))->toBe(['equipo' => 'Operador/a responsable'])
        ->and($acta->firmado)->toBeTrue()
        ->and($imagenes)->toBe(1)
        ->and($xml)->toContain('Firma y sello del operador/a responsable')
        ->toContain('Aclaración: Operadora Ficticia')
        ->toContain('Llamado de seguimiento.')
        ->not->toContain('${')
        ->not->toContain('v:textbox');
});

test('an unsigned phone acta leaves the signature line and blank lines for a paper signature', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)->post(route('actas.store', 'telefonica'), conProfesional(['fecha' => '2026-12-20']))->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('actas.store', 'telefonica'), conProfesional(['fecha' => '2026-12-20', 'relato' => 'Relato breve.']))->assertSessionHasNoErrors();

    [$vacia, $completa] = Acta::orderBy('id')->get()->map(fn (Acta $acta) => documentoDeActa($acta)[0])->all();

    expect(Acta::query()->pluck('firmado')->all())->toBe([false, false])
        ->and($vacia)->toContain('Firma y sello del operador/a responsable')
        ->toContain('……………………………')
        ->and(substr_count($vacia, '<w:p>'))->toBeGreaterThan(substr_count($completa, '<w:p>') + 10)
        ->and($completa)->toContain('Relato breve.');
});

test('the vinculo of an acta is chosen from the tipos_vinculo catalog and only "Otro" is written by hand', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->get(route('actas.create', 'inicial'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('vinculos', fn ($vinculos) => collect($vinculos)->first() === 'Padre'
                && collect($vinculos)->last() === 'Otro'
                && collect($vinculos)->contains('Abuela materna')
                && collect($vinculos)->count() === 17));

    $this->actingAs($admin)
        ->post(route('actas.store', 'inicial'), conProfesional(['vinculo' => 'Vecina']))
        ->assertSessionHasErrors(['vinculo' => 'Elegí un vínculo de la lista.']);

    $this->actingAs($admin)
        ->post(route('actas.store', 'inicial'), conProfesional(['vinculo' => 'Otro']))
        ->assertSessionHasErrors(['vinculo_otro' => 'Escribí cuál es el vínculo.']);

    $this->actingAs($admin)
        ->post(route('actas.store', 'inicial'), conProfesional(['vinculo' => 'Otro', 'vinculo_otro' => 'Madrina']))
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('actas.store', 'inicial'), conProfesional(['vinculo' => 'Abuela materna', 'vinculo_otro' => 'sobrante']))
        ->assertSessionHasNoErrors();

    [$otro, $catalogo] = Acta::query()->oldest('id')->get()->all();

    expect($otro->datos['vinculo'])->toBe('Otro')
        ->and($otro->datos['vinculo_otro'])->toBe('Madrina')
        ->and($catalogo->datos['vinculo'])->toBe('Abuela materna')
        ->and($catalogo->datos['vinculo_otro'])->toBeNull()
        ->and(documentoDeActa($otro)[0])->toContain('Madrina')
        ->and(documentoDeActa($catalogo)[0])->toContain('abuela materna');
});

test('an inactive vinculo is no longer offered nor accepted', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    TipoVinculo::query()->where('nombre', 'Cuñado')->update(['activo' => false]);

    $this->actingAs($admin)
        ->get(route('actas.create', 'inicial'))
        ->assertInertia(fn (Assert $page) => $page->where('vinculos', fn ($vinculos) => ! collect($vinculos)->contains('Cuñado')));

    $this->actingAs($admin)
        ->post(route('actas.store', 'inicial'), conProfesional(['vinculo' => 'Cuñado']))
        ->assertSessionHasErrors(['vinculo' => 'Elegí un vínculo de la lista.']);
});

test('the vinculo text reads the hand-written one for "Otro", the catalog in lowercase and keeps older free text', function () {
    expect(Vinculos::texto(['vinculo' => 'Otro', 'vinculo_otro' => ' Madrina ']))->toBe('Madrina')
        ->and(Vinculos::texto(['vinculo' => 'Otro']))->toBeNull()
        ->and(Vinculos::texto(['vinculo' => 'Tía']))->toBe('tía')
        ->and(Vinculos::texto(['vinculo' => 'referente barrial']))->toBe('referente barrial')
        ->and(Vinculos::texto([]))->toBeNull();
});
