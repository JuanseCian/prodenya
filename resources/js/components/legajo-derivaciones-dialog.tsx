import { router, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarClock,
    CheckCircle2,
    Send,
    XCircle,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { FormEvent } from 'react';

import InputError from '@/components/input-error';
import { MessageSendingIndicator } from '@/components/message-sending-indicator';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { UserAvatar } from '@/components/user-avatar';
import derivacionesRoutes from '@/routes/derivaciones';
import legajosRoutes from '@/routes/legajos';

export interface DerivacionResumen {
    id: number;
    estado: string;
    modo: string;
    motivo: string;
    detalle: string | null;
    fecha_limite: string | null;
    creada_en?: string | null;
    destinatario_id: number;
    destinatario: string | null;
    solicitante: string | null;
    motivo_rechazo: string | null;
    rechazo_valoracion?: 'valido' | 'invalido' | 'pendiente' | null;
}

export interface MotivoRechazo {
    codigo: string;
    etiqueta: string;
}

export interface ResponsableCaso {
    id: number;
    usuario_id: number;
    nombre: string | null;
    avatar?: string | null;
    profesion: string | null;
    rol: string | null;
    es_principal: boolean;
}

export interface ResponsableDisponible {
    id: number;
    name: string;
    profesion: string | null;
    rol: string | null;
}

interface Props {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    legajoId: number;
    responsables: ResponsableCaso[];
    derivaciones: DerivacionResumen[];
    responsablesDisponibles: ResponsableDisponible[];
    usuarioActualId: number;
    puedeIniciar: boolean;
    maxResponsables: number;
    /** Derivación que se resalta y se muestra al abrir (por ejemplo, la de una notificación). */
    destacadaId?: number | null;
    motivosRechazo?: MotivoRechazo[];
    /** Admin y coordinación revisan si un rechazo es válido. */
    puedeValorar?: boolean;
    fontHeading: string;
}

const VALORACIONES: Record<string, { label: string; className: string }> = {
    valido: { label: 'Motivo válido', className: 'text-[#2F6B4F]' },
    invalido: { label: 'Motivo no válido', className: 'text-[#9B4553]' },
    pendiente: {
        label: 'Pendiente de revisión',
        className: 'text-[#8A5D10]',
    },
};

const MOTIVO_OTRO = 'otro';

const ESTADOS: Record<
    string,
    { label: string; className: string; dot: string }
> = {
    pendiente: {
        label: 'Pendiente',
        className: 'bg-[#FDF5E6] text-[#8A5D10]',
        dot: 'bg-[#C98A1B]',
    },
    aceptada: {
        label: 'Aceptada',
        className: 'bg-[#EDF6F0] text-[#2F6B4F]',
        dot: 'bg-[#39795B]',
    },
    rechazada: {
        label: 'Rechazada',
        className: 'bg-[#FCF1F3] text-[#9B4553]',
        dot: 'bg-[#A8493C]',
    },
    cancelada: {
        label: 'Cancelada',
        className: 'bg-[#F1F3F2] text-[#5F6B66]',
        dot: 'bg-[#9AA5A0]',
    },
};

const MODOS: Record<string, string> = {
    adicional: 'Suma un responsable',
    reemplazo: 'Reemplaza a los responsables',
};

const fechaCorta = (valor: string | null | undefined): string | null =>
    valor
        ? new Intl.DateTimeFormat('es-AR', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          }).format(new Date(valor.length === 10 ? `${valor}T12:00:00` : valor))
        : null;

/** Días que faltan para una fecha (negativo si ya pasó). */
const diasHasta = (valor: string): number => {
    const hoy = new Date();
    hoy.setHours(0, 0, 0, 0);

    return Math.round(
        (new Date(`${valor}T00:00:00`).getTime() - hoy.getTime()) / 86_400_000,
    );
};

function Plazo({ derivacion }: { derivacion: DerivacionResumen }) {
    if (!derivacion.fecha_limite) {
        return null;
    }

    const dias = diasHasta(derivacion.fecha_limite);
    const pendiente = derivacion.estado === 'pendiente';
    const fecha = fechaCorta(derivacion.fecha_limite);
    let texto = `Plazo: ${fecha}`;
    let clase = 'text-[#616c7c]';

    if (pendiente && dias < 0) {
        texto = `Venció el ${fecha}`;
        clase = 'font-semibold text-[#A8493C]';
    } else if (pendiente && dias === 0) {
        texto = 'Vence hoy';
        clase = 'font-semibold text-[#A8493C]';
    } else if (pendiente && dias <= 3) {
        texto = `Vence en ${dias} ${dias === 1 ? 'día' : 'días'} (${fecha})`;
        clase = 'font-semibold text-[#8A5D10]';
    }

    return (
        <span className={`inline-flex items-center gap-1 text-xs ${clase}`}>
            <CalendarClock size={13} aria-hidden />
            {texto}
        </span>
    );
}

export function TarjetaDerivacion({
    derivacion,
    destacada,
    esDestinatario,
    motivosRechazo = [],
    puedeValorar = false,
}: {
    derivacion: DerivacionResumen;
    destacada: boolean;
    esDestinatario: boolean;
    motivosRechazo?: MotivoRechazo[];
    puedeValorar?: boolean;
}) {
    const [rechazando, setRechazando] = useState(false);
    const [motivoCodigo, setMotivoCodigo] = useState('');
    const [motivoRechazo, setMotivoRechazo] = useState('');
    const [errores, setErrores] = useState<Record<string, string>>({});
    const [enviando, setEnviando] = useState(false);
    const esOtro = motivoCodigo === MOTIVO_OTRO;
    const puedeConfirmar =
        motivoCodigo !== '' && (!esOtro || motivoRechazo.trim() !== '');
    const valoracion = derivacion.rechazo_valoracion
        ? VALORACIONES[derivacion.rechazo_valoracion]
        : null;
    const estado = ESTADOS[derivacion.estado] ?? ESTADOS.cancelada;
    const pendiente = derivacion.estado === 'pendiente';
    const referencia = useRef<HTMLElement>(null);

    useEffect(() => {
        if (destacada) {
            referencia.current?.scrollIntoView({
                block: 'center',
                behavior: 'smooth',
            });
        }
    }, [destacada]);

    const enviar = (tipo: 'aceptar' | 'rechazar') => {
        router.patch(
            derivacionesRoutes[tipo].url(derivacion.id),
            tipo === 'rechazar'
                ? {
                      motivo_rechazo_codigo: motivoCodigo,
                      motivo_rechazo: esOtro ? motivoRechazo.trim() : '',
                  }
                : {},
            {
                preserveScroll: true,
                onStart: () => setEnviando(true),
                onFinish: () => setEnviando(false),
                onError: (nuevos) => setErrores(nuevos),
                onSuccess: () => {
                    setErrores({});
                    setRechazando(false);
                },
            },
        );
    };

    const valorar = (nueva: 'valido' | 'invalido') => {
        router.patch(
            derivacionesRoutes.valorar.url(derivacion.id),
            { valoracion: nueva },
            {
                preserveScroll: true,
                onStart: () => setEnviando(true),
                onFinish: () => setEnviando(false),
            },
        );
    };

    return (
        <article
            ref={referencia}
            className={`rounded-xl border bg-white p-4 transition-shadow ${
                destacada
                    ? 'border-[#C98A1B]/60 shadow-[0_0_0_3px_rgba(201,138,27,0.15)]'
                    : 'border-[#E4E8E5]'
            }`}
            aria-current={destacada ? 'true' : undefined}
        >
            <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                <span
                    className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ${estado.className}`}
                >
                    <span className={`size-1.5 rounded-full ${estado.dot}`} />
                    {estado.label}
                </span>
                <span className="text-xs text-[#616c7c]">
                    {MODOS[derivacion.modo] ?? derivacion.modo}
                </span>
                {destacada && (
                    <span className="text-xs font-semibold text-[#8A5D10]">
                        · Desde la notificación
                    </span>
                )}
                {derivacion.creada_en && (
                    <span className="ml-auto text-xs text-[#616c7c]">
                        {fechaCorta(derivacion.creada_en)}
                    </span>
                )}
            </div>

            <p className="mt-3 text-[15px] font-semibold text-[#173247]">
                {derivacion.motivo}
            </p>
            <p className="mt-1 flex flex-wrap items-center gap-1.5 text-sm text-[#2B2F36]/70">
                {derivacion.solicitante ?? 'Sin datos'}
                <ArrowRight
                    size={14}
                    className="text-[#5d6f78]"
                    aria-label="derivó a"
                />
                <span className="font-medium text-[#2C4A5E]">
                    {derivacion.destinatario ?? 'Sin destinatario'}
                </span>
            </p>

            {derivacion.fecha_limite && (
                <div className="mt-2">
                    <Plazo derivacion={derivacion} />
                </div>
            )}

            {derivacion.detalle && (
                <p className="mt-3 rounded-lg bg-[#F6F8F7] px-3 py-2.5 text-sm leading-6 whitespace-pre-line text-[#2B2F36]/80">
                    {derivacion.detalle}
                </p>
            )}

            {derivacion.motivo_rechazo && (
                <div className="mt-3 rounded-lg bg-[#FCF1F3] px-3 py-2.5 text-sm leading-6 text-[#9B4553]">
                    <p>
                        <span className="font-semibold">
                            Motivo del rechazo:
                        </span>{' '}
                        {derivacion.motivo_rechazo}
                    </p>
                    {valoracion && (
                        <p
                            className={`mt-1 text-xs font-semibold ${valoracion.className}`}
                        >
                            {valoracion.label}
                        </p>
                    )}
                </div>
            )}

            {puedeValorar && derivacion.estado === 'rechazada' && (
                <div
                    role="group"
                    aria-label="Valoración del rechazo"
                    className="mt-3 flex flex-wrap items-center gap-2 text-xs"
                >
                    <span className="text-[#616c7c]">
                        ¿El motivo es válido?
                    </span>
                    {(['valido', 'invalido'] as const).map((opcion) => (
                        <button
                            key={opcion}
                            type="button"
                            onClick={() => valorar(opcion)}
                            disabled={
                                enviando ||
                                derivacion.rechazo_valoracion === opcion
                            }
                            aria-pressed={
                                derivacion.rechazo_valoracion === opcion
                            }
                            className="inline-flex h-11 items-center rounded-lg border border-[#DCE3DF] bg-white px-3 font-semibold text-[#2C4A5E] transition hover:bg-[#F3F5F4] disabled:opacity-100 aria-pressed:border-[#2C4A5E] aria-pressed:bg-[#EEF3F6] sm:h-8"
                        >
                            {opcion === 'valido' ? 'Válido' : 'No válido'}
                        </button>
                    ))}
                </div>
            )}

            {pendiente && esDestinatario && !rechazando && (
                <div className="mt-4 grid grid-cols-2 gap-2 border-t border-[#EEF0ED] pt-4 sm:flex sm:flex-wrap">
                    <button
                        type="button"
                        onClick={() => enviar('aceptar')}
                        disabled={enviando}
                        className="inline-flex h-11 items-center justify-center gap-1.5 rounded-lg bg-[#397461] px-4 text-sm font-semibold text-white transition hover:bg-[#2F6150] disabled:opacity-60 sm:h-9"
                    >
                        <CheckCircle2 size={15} />
                        Aceptar
                    </button>
                    <button
                        type="button"
                        onClick={() => setRechazando(true)}
                        disabled={enviando}
                        className="inline-flex h-11 items-center justify-center gap-1.5 rounded-lg border border-[#E8D7DA] bg-white px-4 text-sm font-semibold text-[#9B4553] transition hover:bg-[#FCF1F3] disabled:opacity-60 sm:h-9"
                    >
                        <XCircle size={15} />
                        Rechazar
                    </button>
                </div>
            )}

            {pendiente && esDestinatario && rechazando && (
                <form
                    className="mt-4 grid gap-2 border-t border-[#EEF0ED] pt-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        enviar('rechazar');
                    }}
                >
                    <fieldset className="grid gap-1">
                        <legend className="mb-1 text-xs font-semibold text-[#2C4A5E]">
                            ¿Por qué rechazás la derivación?
                        </legend>
                        {motivosRechazo.map((motivo) => (
                            <label
                                key={motivo.codigo}
                                className="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg px-2 text-sm text-[#2B2F36] hover:bg-[#F6F8F7] sm:min-h-9"
                            >
                                <input
                                    type="radio"
                                    name={`motivo-rechazo-codigo-${derivacion.id}`}
                                    value={motivo.codigo}
                                    checked={motivoCodigo === motivo.codigo}
                                    onChange={() =>
                                        setMotivoCodigo(motivo.codigo)
                                    }
                                    className="size-4 accent-[#2C4A5E]"
                                />
                                {motivo.etiqueta}
                            </label>
                        ))}
                    </fieldset>
                    <InputError message={errores.motivo_rechazo_codigo} />
                    {esOtro && (
                        <>
                            <label
                                htmlFor={`motivo-rechazo-${derivacion.id}`}
                                className="text-xs font-semibold text-[#2C4A5E]"
                            >
                                Explicación
                            </label>
                            <textarea
                                id={`motivo-rechazo-${derivacion.id}`}
                                value={motivoRechazo}
                                onChange={(event) =>
                                    setMotivoRechazo(event.target.value)
                                }
                                rows={3}
                                required
                                autoFocus
                                maxLength={1000}
                                className="w-full rounded-lg border border-[#D5D1C6] bg-white px-3 py-2 text-base text-[#2B2F36] outline-none focus:border-[#2C4A5E] sm:text-sm"
                                placeholder="Coordinación revisa este motivo."
                            />
                            <InputError message={errores.motivo_rechazo} />
                        </>
                    )}
                    <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                        <button
                            type="submit"
                            disabled={enviando || !puedeConfirmar}
                            className="inline-flex h-11 items-center justify-center gap-1.5 rounded-lg bg-[#9B4553] px-4 text-sm font-semibold text-white transition hover:bg-[#843845] disabled:opacity-60 sm:h-9"
                        >
                            Confirmar rechazo
                        </button>
                        <button
                            type="button"
                            onClick={() => setRechazando(false)}
                            className="order-first inline-flex h-11 items-center justify-center rounded-lg border border-[#DCE3DF] px-3 text-sm font-medium text-[#2C4A5E] hover:bg-[#F3F5F4] sm:order-none sm:h-9 sm:border-0 sm:text-[#616c7c]"
                        >
                            Volver
                        </button>
                    </div>
                </form>
            )}
        </article>
    );
}

export default function LegajoDerivacionesDialog({
    open,
    onOpenChange,
    legajoId,
    responsables,
    derivaciones,
    responsablesDisponibles,
    usuarioActualId,
    puedeIniciar,
    maxResponsables,
    destacadaId = null,
    motivosRechazo = [],
    puedeValorar = false,
    fontHeading,
}: Props) {
    const alcanzoMaximo = responsables.length >= maxResponsables;
    const esperanMiRespuesta = derivaciones.some(
        (derivacion) =>
            derivacion.estado === 'pendiente' &&
            derivacion.destinatario_id === usuarioActualId,
    );
    /** En celular las dos partes van en pestañas: se abre en el historial si hay algo que responder. */
    const vistaInicial = (): 'historial' | 'nueva' =>
        puedeIniciar && destacadaId === null && !esperanMiRespuesta
            ? 'nueva'
            : 'historial';
    const [vistaMovil, setVistaMovil] = useState<'historial' | 'nueva'>(
        vistaInicial,
    );

    /** Cada vez que se abre, vuelve a la pestaña que corresponde (sin efecto: se ajusta durante el render). */
    const [abiertoAntes, setAbiertoAntes] = useState(open);

    if (open !== abiertoAntes) {
        setAbiertoAntes(open);

        if (open) {
            setVistaMovil(vistaInicial());
        }
    }

    const form = useForm({
        destinatario_id: '',
        modo: 'adicional',
        motivo: '',
        detalle: '',
        fecha_limite: '',
    });

    useEffect(() => {
        if (alcanzoMaximo && form.data.modo === 'adicional') {
            form.setData('modo', 'reemplazo');
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [alcanzoMaximo]);

    /** Primero las que esperan mi respuesta; el resto, del más reciente al más antiguo. */
    const ordenadas = useMemo(
        () =>
            [...derivaciones].sort((a, b) => {
                const esperaA =
                    a.estado === 'pendiente' &&
                    a.destinatario_id === usuarioActualId;
                const esperaB =
                    b.estado === 'pendiente' &&
                    b.destinatario_id === usuarioActualId;

                return Number(esperaB) - Number(esperaA);
            }),
        [derivaciones, usuarioActualId],
    );
    const pendientes = derivaciones.filter(
        (derivacion) => derivacion.estado === 'pendiente',
    ).length;

    const crear = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.post(legajosRoutes.derivaciones.store.url(legajoId), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setVistaMovil('historial');
            },
        });
    };

    const titulo = 'text-sm font-semibold text-[#173247]';
    const campo =
        'h-11 w-full min-w-0 rounded-lg border border-[#D5D1C6] bg-white px-3 text-base font-normal text-[#2B2F36] sm:h-10 sm:text-sm';
    const ocultaEnCelular = (vista: 'historial' | 'nueva') =>
        puedeIniciar && vistaMovil !== vista ? 'max-sm:hidden' : '';

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="flex max-h-[90dvh] flex-col gap-0 overflow-hidden border-[#DCE3DF] bg-[#FBFCFB] p-0 max-sm:top-auto max-sm:bottom-0 max-sm:left-0 max-sm:h-[92dvh] max-sm:max-h-[92dvh] max-sm:max-w-none max-sm:translate-x-0 max-sm:translate-y-0 max-sm:rounded-t-2xl max-sm:rounded-b-none max-sm:border-x-0 max-sm:border-b-0 sm:max-w-2xl [&>button:last-child]:top-3 [&>button:last-child]:right-3 [&>button:last-child]:inline-flex [&>button:last-child]:size-11 [&>button:last-child]:items-center [&>button:last-child]:justify-center [&>button:last-child]:rounded-lg sm:[&>button:last-child]:top-4 sm:[&>button:last-child]:right-4 sm:[&>button:last-child]:size-9 [&>button:last-child]:[&_svg]:size-5">
                <DialogHeader className="border-b border-[#E4E8E5] bg-white px-4 pt-4 pb-3 text-left sm:px-6 sm:pt-6 sm:pb-5">
                    <div className="flex items-start gap-3 pr-12 sm:pr-10">
                        <div className="min-w-0">
                            <DialogTitle
                                className="text-lg leading-snug font-semibold text-[#173247]"
                                style={{ fontFamily: fontHeading }}
                            >
                                Derivaciones y responsables
                            </DialogTitle>
                            <DialogDescription className="sr-only">
                                Responsables actuales, historial y nueva
                                derivación.
                            </DialogDescription>
                            <div className="mt-2 flex flex-wrap gap-2 text-xs">
                                <span className="inline-flex items-center gap-1.5 rounded-full bg-[#F3F5F4] px-2.5 py-1 font-medium text-[#2C4A5E]">
                                    {responsables.length === 0
                                        ? 'Sin responsables'
                                        : `${responsables.length} ${
                                              responsables.length === 1
                                                  ? 'responsable'
                                                  : 'responsables'
                                          }`}
                                </span>
                                {pendientes > 0 && (
                                    <span className="inline-flex items-center gap-1.5 rounded-full bg-[#FDF5E6] px-2.5 py-1 font-semibold text-[#8A5D10]">
                                        <span className="size-1.5 rounded-full bg-[#C98A1B]" />
                                        {pendientes}{' '}
                                        {pendientes === 1
                                            ? 'pendiente'
                                            : 'pendientes'}
                                    </span>
                                )}
                            </div>
                        </div>
                    </div>
                    {puedeIniciar && (
                        <div
                            role="tablist"
                            aria-label="Derivaciones"
                            className="mt-3 grid grid-cols-2 gap-1 rounded-lg bg-[#F1F4F2] p-1 sm:hidden"
                        >
                            {(
                                [
                                    ['historial', 'Historial'],
                                    ['nueva', 'Nueva derivación'],
                                ] as const
                            ).map(([vista, etiqueta]) => (
                                <button
                                    key={vista}
                                    type="button"
                                    role="tab"
                                    aria-selected={vistaMovil === vista}
                                    onClick={() => setVistaMovil(vista)}
                                    className={`inline-flex h-10 items-center justify-center gap-1.5 rounded-md text-sm font-semibold transition ${
                                        vistaMovil === vista
                                            ? 'bg-white text-[#173247] shadow-sm'
                                            : 'text-[#5d6f78]'
                                    }`}
                                >
                                    {etiqueta}
                                    {vista === 'historial' &&
                                        derivaciones.length > 0 && (
                                            <span className="rounded-full bg-[#E4E8E5] px-1.5 text-xs text-[#2C4A5E]">
                                                {derivaciones.length}
                                            </span>
                                        )}
                                </button>
                            ))}
                        </div>
                    )}
                </DialogHeader>

                <div className="flex-1 space-y-6 overflow-y-auto overscroll-contain px-4 py-5 sm:px-6">
                    {responsables.length > 0 && (
                        <section
                            aria-labelledby="derivaciones-responsables"
                            className={ocultaEnCelular('historial')}
                        >
                            <h3
                                id="derivaciones-responsables"
                                className={titulo}
                            >
                                Responsables actuales
                            </h3>
                            <ul className="mt-3 grid gap-2 sm:grid-cols-2">
                                {responsables.map((responsable) => (
                                    <li
                                        key={responsable.id}
                                        className="flex items-center gap-3 rounded-xl border border-[#E4E8E5] bg-white px-3 py-2.5"
                                    >
                                        <UserAvatar
                                            name={responsable.nombre}
                                            src={responsable.avatar}
                                            className="size-9"
                                            fallbackClassName="text-[11px]"
                                        />
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate text-sm font-semibold text-[#2C4A5E]">
                                                {responsable.nombre ??
                                                    'Usuario sin nombre'}
                                            </p>
                                            <p className="truncate text-xs text-[#616c7c]">
                                                {[
                                                    responsable.profesion,
                                                    responsable.rol,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ') ||
                                                    'Sin profesión'}
                                            </p>
                                        </div>
                                        {responsable.es_principal && (
                                            <span className="shrink-0 rounded-full bg-[#EDF3EF] px-2 py-0.5 text-[11px] font-semibold text-[#397461]">
                                                Principal
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    <section
                        aria-labelledby="derivaciones-historial"
                        className={ocultaEnCelular('historial')}
                    >
                        <h3 id="derivaciones-historial" className={titulo}>
                            Historial de derivaciones
                        </h3>
                        {ordenadas.length > 0 ? (
                            <div className="mt-3 space-y-3">
                                {ordenadas.map((derivacion) => (
                                    <TarjetaDerivacion
                                        key={derivacion.id}
                                        derivacion={derivacion}
                                        destacada={
                                            open &&
                                            derivacion.id === destacadaId
                                        }
                                        esDestinatario={
                                            derivacion.destinatario_id ===
                                            usuarioActualId
                                        }
                                        motivosRechazo={motivosRechazo}
                                        puedeValorar={puedeValorar}
                                    />
                                ))}
                            </div>
                        ) : (
                            <p className="mt-3 rounded-xl border border-dashed border-[#DCE3DF] bg-white px-4 py-6 text-center text-sm text-[#616c7c]">
                                Sin derivaciones registradas.
                            </p>
                        )}
                    </section>

                    {puedeIniciar && (
                        <section
                            aria-labelledby="derivaciones-nueva"
                            className={`sm:rounded-xl sm:border sm:border-[#E4E8E5] sm:bg-white sm:p-5 ${ocultaEnCelular('nueva')}`}
                        >
                            <h3
                                id="derivaciones-nueva"
                                className="text-sm font-semibold text-[#173247] max-sm:sr-only"
                            >
                                Nueva derivación
                            </h3>
                            <form
                                id="form-nueva-derivacion"
                                onSubmit={crear}
                                className="grid gap-4 sm:mt-4 [&>*]:min-w-0"
                            >
                                <label className="grid gap-2 text-xs font-semibold text-[#2C4A5E]">
                                    Destinatario
                                    <select
                                        value={form.data.destinatario_id}
                                        onChange={(event) =>
                                            form.setData(
                                                'destinatario_id',
                                                event.target.value,
                                            )
                                        }
                                        className={campo}
                                        required
                                    >
                                        <option value="">
                                            Seleccionar profesional...
                                        </option>
                                        {responsablesDisponibles
                                            .filter(
                                                (responsable) =>
                                                    responsable.id !==
                                                    usuarioActualId,
                                            )
                                            .map((responsable) => (
                                                <option
                                                    key={responsable.id}
                                                    value={responsable.id}
                                                >
                                                    {responsable.name}
                                                    {responsable.profesion
                                                        ? ` · ${responsable.profesion}`
                                                        : ''}
                                                </option>
                                            ))}
                                    </select>
                                    <InputError
                                        message={form.errors.destinatario_id}
                                    />
                                </label>

                                <fieldset className="grid gap-2">
                                    <legend className="mb-2 text-xs font-semibold text-[#2C4A5E]">
                                        Qué pasa con los responsables
                                    </legend>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {[
                                            {
                                                valor: 'adicional',
                                                titulo: 'Sumar responsable',
                                                detalle:
                                                    'Quienes ya están siguen en el caso.',
                                                deshabilitado: alcanzoMaximo,
                                            },
                                            {
                                                valor: 'reemplazo',
                                                titulo: 'Reemplazar responsables',
                                                detalle:
                                                    'La nueva persona queda a cargo.',
                                                deshabilitado: false,
                                            },
                                        ].map((opcion) => (
                                            <label
                                                key={opcion.valor}
                                                className={`flex min-h-14 cursor-pointer items-start gap-3 rounded-lg border px-3 py-3 text-sm transition sm:py-2.5 ${
                                                    form.data.modo ===
                                                    opcion.valor
                                                        ? 'border-[#397461] bg-[#F2F9F4]'
                                                        : 'border-[#D5D1C6] bg-white hover:border-[#9AB8A5]'
                                                } ${opcion.deshabilitado ? 'cursor-not-allowed opacity-50' : ''}`}
                                            >
                                                <input
                                                    type="radio"
                                                    name="modo"
                                                    value={opcion.valor}
                                                    checked={
                                                        form.data.modo ===
                                                        opcion.valor
                                                    }
                                                    disabled={
                                                        opcion.deshabilitado
                                                    }
                                                    onChange={() =>
                                                        form.setData(
                                                            'modo',
                                                            opcion.valor,
                                                        )
                                                    }
                                                    className="mt-1 accent-[#397461]"
                                                />
                                                <span>
                                                    <span className="block font-semibold text-[#2C4A5E]">
                                                        {opcion.titulo}
                                                    </span>
                                                    <span className="block text-xs text-[#616c7c]">
                                                        {opcion.detalle}
                                                    </span>
                                                </span>
                                            </label>
                                        ))}
                                    </div>
                                    {alcanzoMaximo && (
                                        <span className="text-xs text-[#A84635]">
                                            Ya hay {maxResponsables}{' '}
                                            responsables activos (el máximo).
                                            Elegí «Reemplazar responsables».
                                        </span>
                                    )}
                                    <InputError message={form.errors.modo} />
                                </fieldset>

                                <div className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_170px] [&>*]:min-w-0">
                                    <label className="grid gap-2 text-xs font-semibold text-[#2C4A5E]">
                                        Motivo
                                        <Input
                                            value={form.data.motivo}
                                            onChange={(event) =>
                                                form.setData(
                                                    'motivo',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder="Ej. Seguimiento especializado"
                                            className="h-11 border-[#D5D1C6] bg-white text-base font-normal sm:h-10 sm:text-sm"
                                            required
                                        />
                                        <InputError
                                            message={form.errors.motivo}
                                        />
                                    </label>
                                    <label className="grid gap-2 text-xs font-semibold text-[#2C4A5E]">
                                        Fecha límite
                                        <Input
                                            type="date"
                                            value={form.data.fecha_limite}
                                            onChange={(event) =>
                                                form.setData(
                                                    'fecha_limite',
                                                    event.target.value,
                                                )
                                            }
                                            className="h-11 border-[#D5D1C6] bg-white text-base font-normal sm:h-10 sm:text-sm"
                                        />
                                        <InputError
                                            message={form.errors.fecha_limite}
                                        />
                                    </label>
                                </div>

                                <label className="grid gap-2 text-xs font-semibold text-[#2C4A5E]">
                                    Detalle
                                    <textarea
                                        value={form.data.detalle}
                                        onChange={(event) =>
                                            form.setData(
                                                'detalle',
                                                event.target.value,
                                            )
                                        }
                                        rows={3}
                                        className="w-full rounded-lg border border-[#D5D1C6] bg-white px-3 py-2 text-base font-normal text-[#2B2F36] outline-none focus:border-[#2C4A5E] sm:text-sm"
                                        placeholder="Información que la otra persona necesita para tomar el caso."
                                    />
                                    <InputError message={form.errors.detalle} />
                                </label>

                                <div className="hidden gap-3 sm:flex sm:flex-row sm:flex-wrap sm:items-center sm:justify-end">
                                    <MessageSendingIndicator
                                        visible={form.processing}
                                        label="Enviando derivación"
                                        compact
                                        className="w-fit"
                                    />
                                    <button
                                        type="submit"
                                        disabled={form.processing}
                                        className="inline-flex h-11 items-center justify-center gap-2 rounded-lg bg-[#2C4A5E] px-4 text-sm font-semibold text-white transition hover:bg-[#1F394B] disabled:opacity-60 sm:h-10"
                                    >
                                        <Send size={15} />
                                        {form.processing
                                            ? 'Enviando derivación'
                                            : 'Enviar derivación'}
                                    </button>
                                </div>
                            </form>
                        </section>
                    )}
                </div>

                {puedeIniciar && vistaMovil === 'nueva' && (
                    <div className="flex items-center gap-3 border-t border-[#E4E8E5] bg-white px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] sm:hidden">
                        {form.processing && (
                            <MessageSendingIndicator
                                visible
                                label="Enviando"
                                compact
                                className="w-fit shrink-0"
                            />
                        )}
                        <button
                            type="submit"
                            form="form-nueva-derivacion"
                            disabled={form.processing}
                            className="inline-flex h-12 flex-1 items-center justify-center gap-2 rounded-lg bg-[#2C4A5E] px-4 text-base font-semibold text-white transition hover:bg-[#1F394B] disabled:opacity-60"
                        >
                            <Send size={16} />
                            {form.processing
                                ? 'Enviando derivación'
                                : 'Enviar derivación'}
                        </button>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
