<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Consulta de solo lectura a la API de la Dirección de Género.
 *
 * - Al crear un legajo: datos personales por DNI, para precargar el formulario.
 * - En el legajo: marcas de víctima, agresor (y de IVE, si Género lo habilita) del niño y
 *   de su red familiar. Nunca rompe el legajo: si Género no responde, lo informa como «error».
 */
class GeneroLookupService
{
    public const ESTADO_ENCONTRADO = 'encontrado';

    public const ESTADO_SIN_REGISTRO = 'sin_registro';

    public const ESTADO_SIN_CONFIGURAR = 'sin_configurar';

    public const ESTADO_ERROR = 'error';

    private const CACHE_MINUTOS = 10;

    public function configurado(): bool
    {
        return filled(config('services.genero.url')) && filled(config('services.genero.key'));
    }

    /**
     * Datos personales de una persona registrada en Género.
     *
     * @return array{estado: string, persona: ?array{nombre: ?string, apellido: ?string, fecha_nacimiento: ?string, telefono: ?string, direccion: ?string, genero: ?string, provincia: ?string, localidad: ?string, barrio: ?string}}
     */
    public function personaPorDni(string $dni): array
    {
        $dni = preg_replace('/\D/', '', $dni);

        // El autocompletado de Género es abierto: alcanza con la URL (la clave se manda si está).
        if (blank(config('services.genero.url'))) {
            return ['estado' => self::ESTADO_SIN_CONFIGURAR, 'persona' => null];
        }

        if ($dni === '') {
            return ['estado' => self::ESTADO_SIN_REGISTRO, 'persona' => null];
        }

        try {
            $respuesta = $this->cliente()->get("/persona/{$dni}");

            if (! $respuesta->successful()) {
                report(new \RuntimeException("Género respondió {$respuesta->status()} en /persona."));

                return ['estado' => self::ESTADO_ERROR, 'persona' => null];
            }

            if (! $respuesta->json('existe')) {
                return ['estado' => self::ESTADO_SIN_REGISTRO, 'persona' => null];
            }

            $datos = (array) $respuesta->json('data');

            return ['estado' => self::ESTADO_ENCONTRADO, 'persona' => [
                'nombre' => $datos['nombre'] ?? null,
                'apellido' => $datos['apellido'] ?? null,
                'fecha_nacimiento' => isset($datos['fecha_nacimiento']) ? substr((string) $datos['fecha_nacimiento'], 0, 10) : null,
                'telefono' => $datos['telefono'] ?? null,
                'direccion' => $datos['direccion'] ?? null,
                'provincia' => $datos['provincia'] ?? null,
                'localidad' => $datos['localidad'] ?? null,
                'barrio' => $datos['barrio'] ?? null,
                'genero' => match ($datos['sexo'] ?? null) {
                    'Femenino' => 'F',
                    'Masculino' => 'M',
                    'Otro' => 'X',
                    default => null,
                },
            ]];
        } catch (Throwable $e) {
            report($e);

            return ['estado' => self::ESTADO_ERROR, 'persona' => null];
        }
    }

    /**
     * Marcas por DNI. Solo vuelven las personas registradas en Género.
     *
     * @param  list<string>  $dnis
     * @return array{estado: string, personas: array<string, array<string, mixed>>}
     */
    public function marcas(array $dnis): array
    {
        $dnis = collect($dnis)
            ->map(fn ($dni) => preg_replace('/\D/', '', (string) $dni))
            ->filter(fn (string $dni) => preg_match('/^\d{7,8}$/', $dni) === 1)
            ->unique()
            ->sort()
            ->values()
            ->take(30)
            ->all();

        if (! $this->configurado()) {
            return ['estado' => self::ESTADO_SIN_CONFIGURAR, 'personas' => []];
        }

        if ($dnis === []) {
            return ['estado' => self::ESTADO_SIN_REGISTRO, 'personas' => []];
        }

        $clave = 'genero:marcas:'.sha1(implode(',', $dnis));

        if (($guardado = Cache::get($clave)) !== null) {
            return $guardado;
        }

        try {
            $respuesta = $this->cliente()->post('/prodenya/marcas', ['dnis' => $dnis]);

            if (! $respuesta->successful()) {
                report(new \RuntimeException("Género respondió {$respuesta->status()} en /prodenya/marcas."));

                return ['estado' => self::ESTADO_ERROR, 'personas' => []];
            }

            $resultado = [
                'estado' => self::ESTADO_ENCONTRADO,
                'personas' => collect((array) $respuesta->json('personas'))
                    ->filter(fn ($persona) => is_array($persona) && isset($persona['dni']))
                    ->map(fn (array $persona) => [...$persona, 'url' => $this->enlaceSeguro($persona['url'] ?? null)])
                    ->keyBy(fn (array $persona) => (string) $persona['dni'])
                    ->all(),
            ];

            Cache::put($clave, $resultado, now()->addMinutes(self::CACHE_MINUTOS));

            return $resultado;
        } catch (Throwable $e) {
            report($e);

            return ['estado' => self::ESTADO_ERROR, 'personas' => []];
        }
    }

    /**
     * Solo se aceptan enlaces https (o http) al mismo dominio que la API de Género.
     */
    private function enlaceSeguro(mixed $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }

        $esquema = parse_url($url, PHP_URL_SCHEME);
        $dominio = parse_url($url, PHP_URL_HOST);
        $dominioGenero = parse_url((string) config('services.genero.url'), PHP_URL_HOST);

        return in_array($esquema, ['https', 'http'], true) && $dominio !== null && $dominio === $dominioGenero
            ? $url
            : null;
    }

    private function cliente(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.genero.url'), '/'))
            ->when(filled(config('services.genero.key')), fn (PendingRequest $cliente) => $cliente->withHeaders(['API-KEY' => (string) config('services.genero.key')]))
            ->acceptJson()
            ->timeout((int) config('services.genero.timeout', 3))
            ->connectTimeout(2);
    }
}
