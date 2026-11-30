import L from 'leaflet';
import { useEffect, useRef, useState } from 'react';
import 'leaflet/dist/leaflet.css';


import { CATEGORICAL_COLORS } from '@/components/estadisticas-chart';
import type {
    EstadisticasData,
    Problematica,
} from '@/components/estadisticas-types';
import { useAppearance } from '@/hooks/use-appearance';

type Props = {
    data: EstadisticasData['mapaBarrios'];
    problematicas: Problematica[];
};

const SAN_NICOLAS_CENTER: L.LatLngExpression = [-33.334, -60.225];

/**
 * Leaflet escribe los colores como atributos SVG, que no resuelven `var()`,
 * así que se leen los tokens del tema en tiempo de ejecución.
 */
function resolveColor(value: string): string {
    const match = value.match(/^var\((--[^)]+)\)$/);

    if (!match || typeof window === 'undefined') {
        return value;
    }

    return (
        getComputedStyle(document.documentElement)
            .getPropertyValue(match[1])
            .trim() || value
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

export default function EstadisticasMapa({ data, problematicas }: Props) {
    const mapContainer = useRef<HTMLDivElement>(null);
    const map = useRef<L.Map | null>(null);
    const layers = useRef<L.LayerGroup | null>(null);
    const { resolvedAppearance } = useAppearance();
    const availableIds = problematicas
        .filter((problematica) => problematica.total > 0)
        .map((problematica) => problematica.id);
    const colorFor = (id: number): string =>
        CATEGORICAL_COLORS[
            Math.max(availableIds.indexOf(id), 0) % CATEGORICAL_COLORS.length
        ];
    const [selectedIds, setSelectedIds] = useState<number[] | null>(null);
    const visibleIds = selectedIds ?? availableIds;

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
            map.current?.remove();
            map.current = null;
            layers.current = null;
        };
    }, [data.disponible]);

    useEffect(() => {
        if (!map.current || !data.disponible) {
            return;
        }

        layers.current?.remove();
        layers.current = L.layerGroup().addTo(map.current);
        const activeIds = new Set(visibleIds);
        const bounds: L.LatLngTuple[] = [];

        data.zonas.forEach((zona) => {
            const zoneProblems = zona.problematicas.filter((problematica) =>
                activeIds.has(problematica.id),
            );

            if (zoneProblems.length === 0) {
                return;
            }

            zoneProblems.forEach((problematica) => {
                const color = resolveColor(colorFor(problematica.id));
                const circle = L.circleMarker([zona.latitud, zona.longitud], {
                    color,
                    fillColor: color,
                    fillOpacity: 0.45,
                    opacity: 0.85,
                    radius: Math.min(26, 8 + problematica.total * 2),
                    weight: 2,
                });

                circle.bindPopup(
                    `<div class="stats-map-popup"><strong>${escapeHtml(problematica.nombre)}</strong><span>${problematica.total} casos agregados</span><small>Zona protegida: no se muestran domicilios ni personas.</small></div>`,
                );
                circle.addTo(layers.current as L.LayerGroup);
                bounds.push([zona.latitud, zona.longitud]);
            });
        });

        if (bounds.length > 0) {
            map.current.fitBounds(bounds, { padding: [24, 24], maxZoom: 14 });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [data, visibleIds, resolvedAppearance]);

    if (!data.disponible) {
        return (
            <div className="flex min-h-60 items-center justify-center rounded-xl border border-dashed border-border p-6 text-center text-sm text-muted-foreground">
                {data.mensaje}
            </div>
        );
    }

    return (
        <div className="space-y-3">
            <div className="flex max-h-[4.75rem] flex-wrap items-center gap-1.5 overflow-y-auto">
                {problematicas
                    .filter((problematica) => problematica.total > 0)
                    .map((problematica) => {
                        const active = visibleIds.includes(problematica.id);
                        const color = colorFor(problematica.id);

                        return (
                            <label
                                key={problematica.id}
                                className={`inline-flex cursor-pointer items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring ${active ? 'border-border bg-card text-foreground' : 'border-transparent bg-transparent text-muted-foreground line-through decoration-muted-foreground/50'}`}
                            >
                                <input
                                    type="checkbox"
                                    checked={active}
                                    onChange={() =>
                                        setSelectedIds((current) => {
                                            const selected =
                                                current ?? availableIds;

                                            return active
                                                ? selected.filter(
                                                      (id) =>
                                                          id !==
                                                          problematica.id,
                                                  )
                                                : [
                                                      ...selected,
                                                      problematica.id,
                                                  ];
                                        })
                                    }
                                    className="sr-only"
                                />
                                <span
                                    className="size-2 rounded-full"
                                    style={{
                                        backgroundColor: active
                                            ? color
                                            : 'var(--muted-foreground)',
                                    }}
                                />
                                {problematica.nombre}
                            </label>
                        );
                    })}
            </div>
            <div className="relative isolate overflow-hidden rounded-xl border border-border">
                <div
                    ref={mapContainer}
                    role="img"
                    aria-label="Mapa con la distribución geográfica agregada de casos por zona. El detalle en texto está disponible debajo."
                    className="h-[300px] w-full sm:h-[360px]"
                />
                <div className="pointer-events-none absolute bottom-2 left-2 z-[400] max-w-[80%] rounded-md bg-card/90 px-2.5 py-1.5 text-[0.7rem] text-muted-foreground shadow-sm">
                    {data.mensaje}
                </div>
            </div>
            <details className="text-sm">
                <summary className="cursor-pointer text-xs font-medium text-muted-foreground hover:text-foreground">
                    Ver datos del mapa en formato texto
                </summary>
                {data.zonas.length === 0 ? (
                    <p className="mt-2 text-muted-foreground">
                        No hay zonas con datos para mostrar.
                    </p>
                ) : (
                    <table className="mt-2 w-full border-collapse text-left">
                        <caption className="sr-only">
                            Casos agregados por zona y problemática
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col" className="py-1 pr-4">
                                    Zona
                                </th>
                                <th scope="col" className="py-1 pr-4">
                                    Total de casos
                                </th>
                                <th scope="col" className="py-1">
                                    Problemáticas
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {data.zonas.map((zona, index) => (
                                <tr
                                    key={zona.id}
                                    className="border-t border-border"
                                >
                                    <th
                                        scope="row"
                                        className="py-1.5 pr-4 font-medium"
                                    >
                                        Zona {index + 1}
                                    </th>
                                    <td className="py-1.5 pr-4">
                                        {zona.total}
                                    </td>
                                    <td className="py-1.5">
                                        {zona.problematicas
                                            .filter((problematica) =>
                                                visibleIds.includes(
                                                    problematica.id,
                                                ),
                                            )
                                            .map(
                                                (problematica) =>
                                                    `${problematica.nombre} (${problematica.total})`,
                                            )
                                            .join(', ')}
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
