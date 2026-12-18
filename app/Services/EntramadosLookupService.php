<?php

namespace App\Services;

use App\Models\Legajo;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Consulta de solo lectura a la API de Entramados (responsabilidad penal juvenil).
 *
 * El legajo de Prodenya guarda el id del legajo de Entramados la primera vez que se lo
 * encuentra por DNI; desde entonces se consulta por ese id. Nunca rompe el legajo de
 * Prodenya: si la API no responde, lo informa como «error» para que no se confunda con
 * «no tiene causas».
 */
class EntramadosLookupService
{
    public const ESTADO_ENCONTRADO = 'encontrado';

    public const ESTADO_SIN_LEGAJO = 'sin_legajo';

    public const ESTADO_SIN_CONFIGURAR = 'sin_configurar';

    public const ESTADO_ERROR = 'error';

    private const CACHE_MINUTOS = 10;

    /**
     * Resumen penal juvenil del legajo en Entramados.
     *
     * @return array{estado: string, consultado_en: string, legajo: ?array<string, mixed>, causas: list<array<string, mixed>>, intervenciones: list<array<string, mixed>>}
     */
    public function resumenPenal(Legajo $legajo): array
    {
        if (blank(config('services.entramados.url')) || blank(config('services.entramados.key'))) {
            return $this->resultado(self::ESTADO_SIN_CONFIGURAR);
        }

        $parametros = $legajo->entramados_legajo_id
            ? ['id' => $legajo->entramados_legajo_id]
            : ['dni' => preg_replace('/\D/', '', (string) $legajo->persona?->dni)];

        if (($parametros['dni'] ?? null) === '') {
            return $this->resultado(self::ESTADO_SIN_LEGAJO);
        }

        $resumen = Cache::remember(
            'entramados:penal:'.http_build_query($parametros),
            now()->addMinutes(self::CACHE_MINUTOS),
            fn (): array => $this->consultar($parametros),
        );

        // Si falló, no queda en caché: la próxima vez se vuelve a intentar.
        if ($resumen['estado'] === self::ESTADO_ERROR) {
            Cache::forget('entramados:penal:'.http_build_query($parametros));
        }

        if ($resumen['estado'] === self::ESTADO_ENCONTRADO) {
            if ($legajo->entramados_legajo_id === null) {
                $legajo->forceFill(['entramados_legajo_id' => $resumen['legajo']['id'], 'entramados_notificado_en' => null])->saveQuietly();
            }

            // Si todavía no se le pudo avisar a Entramados, se reintenta.
            if ($legajo->entramados_notificado_en === null) {
                $this->notificarVinculo($legajo);
            }
        }

        return $resumen;
    }

    /**
     * Legajo de Entramados para un DNI (aviso al crear un legajo en Prodenya).
     *
     * @return array{estado: string, consultado_en: string, legajo: ?array<string, mixed>, causas: list<array<string, mixed>>, intervenciones: list<array<string, mixed>>}
     */
    public function buscarPorDni(string $dni): array
    {
        $dni = preg_replace('/\D/', '', $dni);

        if (blank(config('services.entramados.url')) || blank(config('services.entramados.key'))) {
            return $this->resultado(self::ESTADO_SIN_CONFIGURAR);
        }

        return $dni === '' ? $this->resultado(self::ESTADO_SIN_LEGAJO) : $this->consultar(['dni' => $dni]);
    }

    /**
     * Vincula el legajo de Prodenya con uno de Entramados ya consultado y se lo informa a Entramados.
     *
     * @param  array<string, mixed>  $legajoEntramados
     */
    public function vincular(Legajo $legajo, array $legajoEntramados): void
    {
        $legajo->forceFill([
            'entramados_legajo_id' => $legajoEntramados['id'],
            'entramados_notificado_en' => null,
        ])->save();

        $this->notificarVinculo($legajo);
    }

    /**
     * Le informa a Entramados a qué legajo de Prodenya quedó vinculado. Si falla, queda
     * pendiente (`entramados_notificado_en` vacío) y se reintenta en la próxima consulta.
     */
    public function notificarVinculo(Legajo $legajo): bool
    {
        if ($legajo->entramados_legajo_id === null || blank(config('services.entramados.url')) || blank(config('services.entramados.key'))) {
            return false;
        }

        try {
            $respuesta = $this->cliente()->post("/penal/{$legajo->entramados_legajo_id}/prodenya", [
                'numero' => $legajo->numero_legajo,
                'url' => route('legajos.show', $legajo),
            ]);

            if (! $respuesta->successful()) {
                report(new \RuntimeException("Entramados respondió {$respuesta->status()} al vincular el legajo {$legajo->id}."));

                return false;
            }

            $legajo->forceFill(['entramados_notificado_en' => now()])->saveQuietly();

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function cliente(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.entramados.url'), '/'))
            ->withHeaders(['API-KEY' => (string) config('services.entramados.key')])
            ->acceptJson()
            ->timeout((int) config('services.entramados.timeout', 3))
            ->connectTimeout(2);
    }

    /**
     * Busca un legajo de Entramados por su número (vínculo manual).
     *
     * @return array{estado: string, consultado_en: string, legajo: ?array<string, mixed>, causas: list<array<string, mixed>>, intervenciones: list<array<string, mixed>>}
     */
    public function buscarPorNumero(string $numero): array
    {
        if (blank(config('services.entramados.url')) || blank(config('services.entramados.key'))) {
            return $this->resultado(self::ESTADO_SIN_CONFIGURAR);
        }

        return $this->consultar(['numero' => trim($numero)]);
    }

    /**
     * @param  array<string, int|string>  $parametros
     * @return array{estado: string, consultado_en: string, legajo: ?array<string, mixed>, causas: list<array<string, mixed>>, intervenciones: list<array<string, mixed>>}
     */
    private function consultar(array $parametros): array
    {
        try {
            $respuesta = $this->cliente()->get('/penal', $parametros);

            if (! $respuesta->successful()) {
                report(new \RuntimeException("Entramados respondió {$respuesta->status()} en /penal."));

                return $this->resultado(self::ESTADO_ERROR);
            }

            if (! $respuesta->json('existe')) {
                return $this->resultado(self::ESTADO_SIN_LEGAJO);
            }

            return $this->resultado(
                self::ESTADO_ENCONTRADO,
                (array) $respuesta->json('legajo'),
                array_values((array) $respuesta->json('causas', [])),
                array_values((array) $respuesta->json('intervenciones', [])),
            );
        } catch (Throwable $e) {
            report($e);

            return $this->resultado(self::ESTADO_ERROR);
        }
    }

    /**
     * @param  ?array<string, mixed>  $legajo
     * @param  list<array<string, mixed>>  $causas
     * @param  list<array<string, mixed>>  $intervenciones
     * @return array{estado: string, consultado_en: string, legajo: ?array<string, mixed>, causas: list<array<string, mixed>>, intervenciones: list<array<string, mixed>>}
     */
    private function resultado(string $estado, ?array $legajo = null, array $causas = [], array $intervenciones = []): array
    {
        return [
            'estado' => $estado,
            'consultado_en' => now()->toIso8601String(),
            'legajo' => $legajo,
            'causas' => $causas,
            'intervenciones' => $intervenciones,
        ];
    }
}
