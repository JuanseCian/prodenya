<?php

use App\Models\AuditoriaEvento;
use App\Models\User;
use App\Services\FirmaUsuarioService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake(FirmaUsuarioService::DISCO);

    DB::table('roles')->insert(collect([
        1 => 'admin', 2 => 'operador', 3 => 'consulta', 4 => 'coordinador',
        5 => 'profesional', 6 => 'administrativo', 7 => 'oficios',
    ])->map(fn (string $nombre, int $id) => ['id' => $id, 'nombre' => $nombre, 'descripcion' => $nombre, 'creado_en' => now()])->values()->all());

    $this->admin = User::factory()->create(['rol_id' => 1]);
    $this->profesional = User::factory()->create(['rol_id' => 5]);
});

/**
 * Firma de prueba: fondo blanco con un trazo oscuro en el medio.
 */
function imagenDeFirma(int $ancho = 1200, int $alto = 400, string $tipo = 'png'): UploadedFile
{
    $imagen = imagecreatetruecolor($ancho, $alto);
    imagefill($imagen, 0, 0, (int) imagecolorallocate($imagen, 255, 255, 255));
    imagefilledrectangle($imagen, (int) ($ancho * 0.2), (int) ($alto * 0.45), (int) ($ancho * 0.8), (int) ($alto * 0.55), (int) imagecolorallocate($imagen, 20, 40, 80));
    $ruta = tempnam(sys_get_temp_dir(), 'firma');
    $tipo === 'png' ? imagepng($imagen, $ruta) : imagejpeg($imagen, $ruta, 95);

    return new UploadedFile($ruta, "firma.{$tipo}", $tipo === 'png' ? 'image/png' : 'image/jpeg', null, true);
}

test('cada usuario guarda su firma como PNG acotado y con fondo transparente', function () {
    $this->actingAs($this->profesional)
        ->post(route('profile.firma.update'), ['firma' => imagenDeFirma()])
        ->assertRedirect(route('profile.edit'));

    $ruta = $this->profesional->refresh()->firma_path;
    expect($ruta)->toStartWith('firmas/')->toEndWith('.png')
        ->and($this->profesional->firma_actualizada_en)->not->toBeNull();
    Storage::disk(FirmaUsuarioService::DISCO)->assertExists($ruta);

    $imagen = imagecreatefromstring(Storage::disk(FirmaUsuarioService::DISCO)->get($ruta));
    expect(imagesx($imagen))->toBe(600)->and(imagesy($imagen))->toBe(200);

    $alfa = fn (int $x, int $y): int => (imagecolorat($imagen, $x, $y) >> 24) & 0x7F;
    expect($alfa(5, 5))->toBe(127)
        ->and($alfa(300, 100))->toBe(0);

    expect(AuditoriaEvento::query()->where('evento', 'usuario.firma_actualizada')->count())->toBe(1);
});

test('una firma en JPG también se acepta y se guarda en PNG', function () {
    $this->actingAs($this->profesional)
        ->post(route('profile.firma.update'), ['firma' => imagenDeFirma(800, 300, 'jpg')])
        ->assertSessionHasNoErrors();

    $contenido = Storage::disk(FirmaUsuarioService::DISCO)->get($this->profesional->refresh()->firma_path);
    expect(substr($contenido, 0, 8))->toBe("\x89PNG\r\n\x1a\n");
});

test('reemplazar la firma borra el archivo anterior', function () {
    $this->actingAs($this->profesional)->post(route('profile.firma.update'), ['firma' => imagenDeFirma()]);
    $anterior = $this->profesional->refresh()->firma_path;

    $this->actingAs($this->profesional)->post(route('profile.firma.update'), ['firma' => imagenDeFirma(900, 300)]);

    Storage::disk(FirmaUsuarioService::DISCO)->assertMissing($anterior);
    Storage::disk(FirmaUsuarioService::DISCO)->assertExists($this->profesional->refresh()->firma_path);
    expect(Storage::disk(FirmaUsuarioService::DISCO)->files(FirmaUsuarioService::CARPETA))->toHaveCount(1);
});

test('la firma solo acepta imágenes PNG o JPG de hasta 2 MB', function (UploadedFile $archivo) {
    $this->actingAs($this->profesional)
        ->post(route('profile.firma.update'), ['firma' => $archivo])
        ->assertSessionHasErrors('firma');

    expect($this->profesional->refresh()->firma_path)->toBeNull();
})->with([
    'pdf' => fn () => UploadedFile::fake()->create('firma.pdf', 10, 'application/pdf'),
    'texto disfrazado de png' => fn () => UploadedFile::fake()->createWithContent('firma.png', '<?php echo 1;'),
    'muy pesada' => fn () => UploadedFile::fake()->image('firma.png', 800, 300)->size(3000),
    'muy chica' => fn () => UploadedFile::fake()->image('firma.png', 10, 10),
]);

test('cada usuario ve solo su propia firma y sin caché compartida', function () {
    $this->actingAs($this->profesional)->post(route('profile.firma.update'), ['firma' => imagenDeFirma()]);

    $this->actingAs($this->profesional)
        ->get(route('firma.propia'))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeaderContains('Cache-Control', 'no-store');

    $this->actingAs($this->admin)->get(route('firma.propia'))->assertNotFound();
    auth()->logout();
    $this->get(route('firma.propia'))->assertRedirect();
});

test('quitar la firma borra el archivo y queda auditado', function () {
    $this->actingAs($this->profesional)->post(route('profile.firma.update'), ['firma' => imagenDeFirma()]);
    $ruta = $this->profesional->refresh()->firma_path;

    $this->actingAs($this->profesional)->delete(route('profile.firma.destroy'))->assertRedirect(route('profile.edit'));

    Storage::disk(FirmaUsuarioService::DISCO)->assertMissing($ruta);
    expect($this->profesional->refresh()->firma_path)->toBeNull()
        ->and(AuditoriaEvento::query()->where('evento', 'usuario.firma_eliminada')->exists())->toBeTrue();
});

test('el perfil y las páginas saben si hay firma, sin exponer la ruta del archivo', function () {
    $this->actingAs($this->profesional)->post(route('profile.firma.update'), ['firma' => imagenDeFirma()]);

    $this->actingAs($this->profesional->refresh())
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.firmaGuardada', true)
            ->missing('auth.user.firma_path')
            ->where('firma.existe', true)
            ->whereType('firma.actualizadaEn', 'string'));
});

test('el administrador puede ver, cargar y quitar la firma de otro usuario', function () {
    $this->actingAs($this->admin)
        ->from(route('admin.usuarios.index', ['usuario' => $this->profesional->id]))
        ->post(route('admin.usuarios.firma.update', $this->profesional), ['firma' => imagenDeFirma()])
        ->assertRedirect(route('admin.usuarios.index', ['usuario' => $this->profesional->id]));

    $ruta = $this->profesional->refresh()->firma_path;
    Storage::disk(FirmaUsuarioService::DISCO)->assertExists($ruta);

    $this->actingAs($this->admin)->get(route('admin.usuarios.firma', $this->profesional))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->actingAs($this->admin)
        ->get(route('admin.usuarios.index', ['usuario' => $this->profesional->id]))
        ->assertOk()
        ->assertSee('Firma electrónica')
        ->assertSee(route('admin.usuarios.firma', $this->profesional), false);

    $this->actingAs($this->admin)->delete(route('admin.usuarios.firma.destroy', $this->profesional))->assertRedirect();
    Storage::disk(FirmaUsuarioService::DISCO)->assertMissing($ruta);
    expect($this->profesional->refresh()->firma_path)->toBeNull();
});

test('solo el administrador gestiona firmas ajenas', function (int $rol) {
    $usuario = User::factory()->create(['rol_id' => $rol]);
    $this->actingAs($this->profesional)->post(route('profile.firma.update'), ['firma' => imagenDeFirma()]);

    $this->actingAs($usuario)->get(route('admin.usuarios.firma', $this->profesional))->assertForbidden();
    $this->actingAs($usuario)->post(route('admin.usuarios.firma.update', $this->profesional), ['firma' => imagenDeFirma()])->assertForbidden();
    $this->actingAs($usuario)->delete(route('admin.usuarios.firma.destroy', $this->profesional))->assertForbidden();

    expect($this->profesional->refresh()->firma_path)->not->toBeNull();
})->with(['coordinador' => 4, 'profesional' => 5, 'administrativo' => 6]);
