import L from 'leaflet';
import { useEffect, useId, useMemo, useRef, useState } from 'react';
import 'leaflet/dist/leaflet.css';

import type {
    BarrioMapa,
    EstadisticasData,
} from '@/components/estadisticas-types';

type Props = {
    data: EstadisticasData['mapaBarrios'];
    /** Al tocar un barrio se aplica (o quita) el filtro por ese barrio. */
    onSelect?: (barrioId: number) => void;
    esActivo?: (barrioId: number) => boolean;
};

export type MetricaMapa = 'legajos' | 'intervenciones';

const SAN_NICOLAS_CENTER: L.LatLngExpression = [-33.334, -60.225];

const METRICAS: Array<{ value: MetricaMapa; label: string }> = [
    { value: 'legajos', label: 'Legajos' },
    { value: 'intervenciones', label: 'Intervenciones' },
];

const RADIO_MINIMO = 6;
const RADIO_MAXIMO = 22;

const selectClass =
    'h-10 w-full rounded-lg border border-[var(--bi-line)] bg-[var(--bi-card)] px-3 text-sm text-[var(--bi-ink)] outline-none transition focus:border-[var(--bi-blue)] focus:ring-2 focus:ring-[var(--bi-blue-soft)]';

/**
 * Leaflet escribe los colores como atributos SVG, que no resuelven `var()`,
 * así que se leen los tokens del tema en tiempo de ejecución.
 */
function resolveColor(token: string, fallback: string): string {
    if (typeof window === 'undefined') {
        return fallback;
    }

    return (
        getComputedStyle(document.documentElement)
            .getPropertyValue(token)
            .trim() || fallback
    );
}

function escapeHtml(value: string): string {
    return value.replace(
        /[&<>'"]/g,
        (character) =>
            ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                "'": '&#039;',
                '"': '&quot;',
            })[character] ?? character,
    );
}

/** Cantidad de un barrio según la métrica y, si hay una elegida, la problemática. */
export function valorBarrio(
    barrio: BarrioMapa,
    metrica: MetricaMapa,
    problematicaId: number | null,
): number {
    if (problematicaId === null) {
        return barrio[metrica];
    }

    return (
        barrio.problematicas.find(
            (problematica) => problematica.id === problematicaId,
        )?.[metrica] ?? 0
    );
}

/** El área del círculo es proporcional a la cantidad, no el radio. */
export function radioBurbuja(valor: number, maximo: number): number {
    if (valor <= 0 || maximo <= 0) {
        return 0;
    }

    return (
        RADIO_MINIMO + (RADIO_MAXIMO - RADIO_MINIMO) * Math.sqrt(valor / maximo)
    );
}

export default function EstadisticasMapa({ data, onSelect, esActivo }: Props) {
    const mapContainer = useRef<HTMLDivElement>(null);
    const map = useRef<L.Map | null>(null);
    const layers = useRef<L.LayerGroup | null>(null);
    const ajustado = useRef(false);
    const [metrica, setMetrica] = useState<MetricaMapa>('legajos');
    const [problematicaId, setProblematicaId] = useState<number | null>(null);
    const [zonaId, setZonaId] = useState<number | null>(null);
    const problematicaSelectId = useId();
    const zonaSelectId = useId();

    const problematicas = useMemo(() => {
        const totales = new Map<number, { nombre: string; total: number }>();

        data.barrios.forEach((barrio) =>
            barrio.problematicas.forEach((problematica) => {
                const actual = totales.get(problematica.id);
                totales.set(problematica.id, {
                    nombre: problematica.nombre,
                    total: (actual?.total ?? 0) + problematica.legajos,
                });
            }),
        );

        return [...totales.entries()]
            .map(([id, { nombre, total }]) => ({ id, nombre, total }))
            .sort(
                (a, b) => b.total - a.total || a.nombre.localeCompare(b.nombre),
            );
    }, [data.barrios]);

    const zonas = useMemo(() => {
        const nombres = new Map<number, string>();

        data.barrios.forEach((barrio) => {
            if (barrio.zonaId !== null && barrio.zona) {
                nombres.set(barrio.zonaId, barrio.zona);
            }
        });

        return [...nombres.entries()]
            .map(([id, nombre]) => ({ id, nombre }))
            .sort((a, b) => a.id - b.id);
    }, [data.barrios]);

    const barriosVisibles = useMemo(
        () =>
            data.barrios
                .filter((barrio) => zonaId === null || barrio.zonaId === zonaId)
                .map((barrio) => ({
                    barrio,
                    valor: valorBarrio(barrio, metrica, problematicaId),
                }))
                .filter(({ valor }) => valor > 0)
                .sort(
                    (a, b) =>
                        b.valor - a.valor ||
                        a.barrio.nombre.localeCompare(b.barrio.nombre),
                ),
        [data.barrios, metrica, problematicaId, zonaId],
    );
    const valorMaximo = barriosVisibles[0]?.valor ?? 0;

    useEffect(() => {
        if (!data.disponible || !mapContainer.current || map.current) {
            return;
        }

        map.current = L.map(mapContainer.current, {
            center: SAN_NICOLAS_CENTER,
            zoom: 13,
            scrollWheelZoom: false,
            zoomControl: true,
        });

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19,
        }).addTo(map.current);

        return () => {
            map.current?.stop();
            map.current?.remove();
            map.current = null;
            layers.current = null;
            ajustado.current = false;
        };
    }, [data.disponible]);

    useEffect(() => {
        if (!map.current) {
            return;
        }

        layers.current?.remove();
        layers.current = L.layerGroup().addTo(map.current);

        const relleno = resolveColor('--bi-blue', '#1e70e4');
        const borde = resolveColor('--bi-card', '#ffffff');
        const activo = resolveColor('--bi-ink', '#0f172a');

        // De mayor a menor, así los barrios chicos quedan arriba y se pueden tocar.
        barriosVisibles.forEach(({ barrio, valor }) => {
            const seleccionado = esActivo?.(barrio.id) ?? false;
            const circulo = L.circleMarker([barrio.latitud, barrio.longitud], {
                radius: radioBurbuja(valor, valorMaximo),
                color: seleccionado ? activo : borde,
                weight: seleccionado ? 3 : 2,
                fillColor: relleno,
                fillOpacity: 0.55,
                opacity: 1,
            });

            circulo.bindTooltip(
                `<div class="stats-map-popup"><strong>${escapeHtml(barrio.nombre)}</strong>${barrio.zona ? `<span>Zona ${escapeHtml(barrio.zona)}</span>` : ''}<span>${valorBarrio(barrio, 'legajos', problematicaId)} legajos · ${valorBarrio(barrio, 'intervenciones', problematicaId)} intervenciones</span>${onSelect ? '<small>Tocá para filtrar por este barrio.</small>' : ''}</div>`,
                { direction: 'top', sticky: true },
            );

            if (onSelect) {
                circulo.on('click', () => onSelect(barrio.id));
            }

            circulo.addTo(layers.current as L.LayerGroup);
        });

        // Se encuadra una sola vez, para no mover el mapa al cambiar de métrica o filtro.
        if (!ajustado.current && barriosVisibles.length > 0) {
            map.current.fitBounds(
                barriosVisibles.map(({ barrio }) => [
                    barrio.latitud,
                    barrio.longitud,
                ]),
                // Sin animación: si el panel se desmonta a mitad del zoom, Leaflet falla.
                { padding: [32, 32], maxZoom: 14, animate: false },
            );
            ajustado.current = true;
        }
    }, [barriosVisibles, valorMaximo, problematicaId, onSelect, esActivo]);

    if (!data.disponible) {
        return (
            <div className="flex min-h-60 items-center justify-center rounded-xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground">
                {data.mensaje}
            </div>
        );
    }

    const nombreMetrica = metrica === 'legajos' ? 'legajos' : 'intervenciones';

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-end gap-3">
                <div
                    className="inline-flex rounded-lg bg-[var(--bi-icon-bg)] p-0.5 text-xs font-semibold"
                    role="radiogroup"
                    aria-label="Medir por"
                >
                    {METRICAS.map((opcion) => (
                        <button
                            key={opcion.value}
                            type="button"
                            role="radio"
                            aria-checked={metrica === opcion.value}
                            onClick={() => setMetrica(opcion.value)}
                            className={`min-h-9 rounded-md px-3 py-1 transition ${metrica === opcion.value ? 'bg-[var(--bi-card)] text-[var(--bi-blue)] shadow-sm' : 'text-[var(--bi-muted)]'}`}
                        >
                            {opcion.label}
                        </button>
                    ))}
                </div>
                {zonas.length > 1 && (
                    <div className="min-w-32 flex-1 sm:max-w-44">
                        <label
                            htmlFor={zonaSelectId}
                            className="mb-1 block text-xs font-medium text-[var(--bi-muted)]"
                        >
                            Zona
                        </label>
                        <select
                            id={zonaSelectId}
                            value={zonaId ?? ''}
                            onChange={(evento) =>
                                setZonaId(
                                    evento.target.value
                                        ? Number(evento.target.value)
                                        : null,
                                )
                            }
                            className={selectClass}
                        >
                            <option value="">Todas</option>
                            {zonas.map((zona) => (
                                <option key={zona.id} value={zona.id}>
                                    {zona.nombre}
                                </option>
                            ))}
                        </select>
                    </div>
                )}
                {problematicas.length > 0 && (
                    <div className="min-w-40 flex-1 sm:max-w-64">
                        <label
                            htmlFor={problematicaSelectId}
                            className="mb-1 block text-xs font-medium text-[var(--bi-muted)]"
                        >
                            Problemática
                        </label>
                        <select
                            id={problematicaSelectId}
                            value={problematicaId ?? ''}
                            onChange={(evento) =>
                                setProblematicaId(
                                    evento.target.value
                                        ? Number(evento.target.value)
                                        : null,
                                )
                            }
                            className={selectClass}
                        >
                            <option value="">Todas</option>
                            {problematicas.map((problematica) => (
                                <option
                                    key={problematica.id}
                                    value={problematica.id}
                                >
                                    {problematica.nombre}
                                </option>
                            ))}
                        </select>
                    </div>
                )}
            </div>
            <div className="relative isolate overflow-hidden rounded-xl border border-border">
                <div
                    ref={mapContainer}
                    role="img"
                    aria-label={`Mapa de San Nicolás con un círculo por barrio, de tamaño según la cantidad de ${nombreMetrica}. El detalle en texto está disponible debajo.`}
                    className="h-[300px] w-full sm:h-[360px]"
                />
                <div className="pointer-events-none absolute right-2 bottom-2 z-[400] flex items-end gap-2 rounded-md bg-card/90 px-2.5 py-1.5 text-[0.7rem] text-muted-foreground shadow-sm">
                    {valorMaximo > 0 && (
                        <>
                            <span
                                className="rounded-full border-2 border-[var(--bi-card)] bg-[var(--bi-blue)]/55"
                                style={{
                                    width: RADIO_MINIMO * 2,
                                    height: RADIO_MINIMO * 2,
                                }}
                                aria-hidden="true"
                            />
                            <span
                                className="rounded-full border-2 border-[var(--bi-card)] bg-[var(--bi-blue)]/55"
                                style={{
                                    width: RADIO_MAXIMO,
                                    height: RADIO_MAXIMO,
                                }}
                                aria-hidden="true"
                            />
                            <span>
                                Más grande = más {nombreMetrica} (máx.{' '}
                                {valorMaximo})
                            </span>
                        </>
                    )}
                </div>
                <div className="pointer-events-none absolute top-2 right-2 z-[400] max-w-[60%] rounded-md bg-card/90 px-2.5 py-1.5 text-[0.7rem] text-muted-foreground shadow-sm">
                    {barriosVisibles.length === 0 && data.barrios.length > 0
                        ? `No hay ${nombreMetrica} para esta selección.`
                        : data.mensaje}
                </div>
            </div>
            <details className="text-sm">
                <summary className="cursor-pointer text-xs font-medium text-muted-foreground hover:text-foreground">
                    Ver datos del mapa en formato texto
                </summary>
                {barriosVisibles.length === 0 ? (
                    <p className="mt-2 text-muted-foreground">
                        No hay barrios con datos para mostrar.
                    </p>
                ) : (
                    <table className="mt-2 w-full border-collapse text-left">
                        <caption className="sr-only">
                            Legajos e intervenciones por barrio
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col" className="py-1 pr-4">
                                    Barrio
                                </th>
                                <th scope="col" className="py-1 pr-4">
                                    Zona
                                </th>
                                <th scope="col" className="py-1 pr-4">
                                    Legajos
                                </th>
                                <th scope="col" className="py-1">
                                    Intervenciones
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {barriosVisibles.map(({ barrio }) => (
                                <tr
                                    key={barrio.id}
                                    className="border-t border-border"
                                >
                                    <th
                                        scope="row"
                                        className="py-1.5 pr-4 font-medium"
                                    >
                                        {barrio.nombre}
                                    </th>
                                    <td className="py-1.5 pr-4">
                                        {barrio.zona ?? '—'}
                                    </td>
                                    <td className="py-1.5 pr-4">
                                        {valorBarrio(
                                            barrio,
                                            'legajos',
                                            problematicaId,
                                        )}
                                    </td>
                                    <td className="py-1.5">
                                        {valorBarrio(
                                            barrio,
                                            'intervenciones',
                                            problematicaId,
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </details>
        </div>
    );
}
