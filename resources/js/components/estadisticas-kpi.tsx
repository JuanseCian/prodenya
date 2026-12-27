import type { EstadisticasData } from '@/components/estadisticas-types';

/**
 * Variación porcentual entre dos períodos; null cuando no hay base de comparación.
 */
export function variacion(
    actual: number,
    anterior: number | undefined,
): number | null {
    if (anterior === undefined || anterior === 0) {
        return null;
    }

    return Math.round(((actual - anterior) / anterior) * 100);
}

type Kpis = EstadisticasData['kpis'];

/**
 * Devuelve la variación de un KPI de flujo frente al período de comparación
 * y la etiqueta que la describe. Los KPIs de stock no deben usarlo.
 */
export function crearComparador(
    data: Pick<EstadisticasData, 'kpis' | 'comparacion' | 'filtros'>,
): { delta: (key: keyof Kpis) => number | null; label: string } {
    return {
        delta: (key) =>
            data.comparacion
                ? variacion(data.kpis[key], data.comparacion.kpis[key])
                : null,
        label:
            data.filtros.comparar === 'anio_anterior'
                ? 'vs. mismo período del año anterior'
                : 'vs. período anterior',
    };
}
