import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Link2 } from 'lucide-react';
import { useState } from 'react';

import ActaContenido from '@/components/acta-contenido';
import DescargarActaMenu from '@/components/descargar-acta-menu';
import { Button } from '@/components/ui/button';
import VincularActaDialog from '@/components/vincular-acta-dialog';
import actasRoutes from '@/routes/actas';

interface LegajoAdicional {
    legajo: { id: number; numero_legajo: string; url: string };
    vista_url: string;
}

interface ActaVista {
    id: number;
    etiqueta: string;
    titulo: string;
    fecha: string | null;
    firmado: boolean;
    requiere_firma: boolean;
    creado_por: string | null;
    creado_en: string | null;
    legajo: { numero_legajo: string; url: string } | null;
    legajos_adicionales: LegajoAdicional[];
    descarga_url: string;
    descarga_pdf_url: string;
    vincular_url: string;
    firmas: { rol_label: string; nombre: string }[];
    secciones: {
        titulo: string;
        campos: { label: string; valor: string }[];
        texto: boolean;
    }[];
}

interface Props {
    acta: ActaVista;
}

const fecha = (valor: string | null): string =>
    valor
        ? new Intl.DateTimeFormat('es-AR').format(new Date(`${valor}T12:00:00`))
        : '—';

export default function ActaVista({ acta }: Props) {
    const [vinculando, setVinculando] = useState(false);

    return (
        <>
            <Head title={`Ver ${acta.etiqueta}`} />
            <main className="admin-page-shell min-h-screen bg-background px-4 py-6 sm:px-6 lg:px-8">
                <div className="mx-auto max-w-5xl space-y-5">
                    <Link
                        href={acta.legajo?.url ?? actasRoutes.pendientes.url()}
                        className="inline-flex min-h-11 items-center gap-1.5 text-sm text-muted-foreground hover:text-foreground sm:min-h-0"
                    >
                        <ArrowLeft className="size-4" />
                        Volver
                    </Link>

                    <article className="overflow-hidden rounded-2xl border border-border bg-card shadow-sm">
                        <header className="border-b border-border px-5 py-5 sm:px-6">
                            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                                <div className="min-w-0">
                                    <p className="text-sm font-medium text-primary">
                                        {acta.etiqueta}
                                    </p>
                                    <h1 className="mt-0.5 text-2xl font-semibold tracking-tight break-words text-foreground">
                                        {acta.titulo}
                                    </h1>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        Fecha: {fecha(acta.fecha)}
                                        {acta.legajo &&
                                            ` · Legajo ${acta.legajo.numero_legajo}`}
                                        {acta.creado_por &&
                                            ` · Cargada por ${acta.creado_por}`}
                                    </p>
                                </div>
                                <div className="flex shrink-0 flex-wrap items-start gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setVinculando(true)}
                                    >
                                        <Link2 className="size-3.5" />
                                        {acta.legajo
                                            ? 'Vincular a otro legajo'
                                            : 'Vincular a un legajo'}
                                    </Button>
                                    <DescargarActaMenu
                                        wordUrl={acta.descarga_url}
                                        pdfUrl={acta.descarga_pdf_url}
                                        etiqueta={acta.etiqueta}
                                        variant="outline"
                                    />
                                </div>
                            </div>
                            <p className="mt-4 text-xs font-medium text-muted-foreground">
                                {acta.requiere_firma
                                    ? acta.firmado
                                        ? 'Acta firmada digitalmente.'
                                        : 'Acta sin todas las firmas requeridas.'
                                    : 'Acta sin firma digital requerida.'}
                            </p>

                            {acta.legajos_adicionales.length > 0 && (
                                <div className="mt-4 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                    <span className="font-medium">
                                        También vinculada a:
                                    </span>
                                    {acta.legajos_adicionales.map((item) => (
                                        <Link
                                            key={item.legajo.id}
                                            href={item.vista_url}
                                            className="inline-flex min-h-11 items-center rounded-full bg-secondary px-3 font-medium text-secondary-foreground hover:bg-accent sm:min-h-7"
                                        >
                                            Legajo {item.legajo.numero_legajo}
                                        </Link>
                                    ))}
                                </div>
                            )}
                        </header>

                        <ActaContenido acta={acta} />
                    </article>
                </div>
            </main>

            <VincularActaDialog
                acta={vinculando ? acta : null}
                onClose={() => setVinculando(false)}
            />
        </>
    );
}
