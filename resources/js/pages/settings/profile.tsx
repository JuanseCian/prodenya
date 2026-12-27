import { Form, Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Check,
    ChevronRight,
    ImageOff,
    PenLine,
    Trash2,
    Upload,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import FirmaUsuarioController from '@/actions/App/Http/Controllers/FirmaUsuarioController';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import CampoArchivo from '@/components/campo-archivo';
import FirmaDigital from '@/components/firma-digital';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { cn } from '@/lib/utils';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { send } from '@/routes/verification';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

type FirmaDelPerfil = {
    id: number;
    origen: 'dibujo' | 'imagen';
    creadaEn: string | null;
    url: string;
};

type AccountDetails = {
    role: string | null;
    createdAt: string | null;
    lastAccess: string | null;
};

type Paso = {
    id: string;
    numero: number;
    titulo: string;
    completo: boolean;
};

function formatDate(value: string | null, withTime = false): string {
    if (!value) {
        return 'No registrado';
    }

    return new Date(value).toLocaleString('es-AR', {
        dateStyle: 'medium',
        ...(withTime ? { timeStyle: 'short' } : {}),
    });
}

function NumeroPaso({
    numero,
    completo,
}: {
    numero: number;
    completo: boolean;
}) {
    return (
        <span
            className={cn(
                'flex size-7 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                completo
                    ? 'bg-[#2C4A5E] text-white'
                    : 'border border-[#C9D3CE] bg-white text-[#4D5D64]',
            )}
            aria-hidden
        >
            {completo ? <Check className="size-3.5" /> : numero}
        </span>
    );
}

function BloquePerfil({
    paso,
    descripcion,
    children,
}: {
    paso: Paso;
    descripcion?: string;
    children: ReactNode;
}) {
    return (
        <section
            id={paso.id}
            aria-labelledby={`${paso.id}-titulo`}
            className="scroll-mt-24 rounded-xl border border-[#E1E7E3] bg-white"
        >
            <header className="flex items-start gap-3 border-b border-[#EEF2EF] px-4 py-4 sm:px-6">
                <NumeroPaso numero={paso.numero} completo={paso.completo} />
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h2
                            id={`${paso.id}-titulo`}
                            className="text-base font-semibold text-[#2B2F36]"
                        >
                            {paso.titulo}
                        </h2>
                        <span
                            className={cn(
                                'text-xs font-medium',
                                paso.completo
                                    ? 'text-[#39795B]'
                                    : 'text-[#8A6A2F]',
                            )}
                        >
                            {paso.completo ? 'Completo' : 'Pendiente'}
                        </span>
                    </div>
                    {descripcion && (
                        <p className="mt-1 text-sm text-[#5B6B73]">
                            {descripcion}
                        </p>
                    )}
                </div>
            </header>
            <div className="px-4 py-5 sm:px-6">{children}</div>
        </section>
    );
}

function AgregarFirma() {
    const [modo, setModo] = useState<'dibujo' | 'imagen'>('dibujo');
    const [lienzo, setLienzo] = useState(0);
    const dibujo = useForm<{ dibujo: string }>({ dibujo: '' });
    const foto = useForm<{ firma: File | null }>({ firma: null });
    const opciones = { preserveScroll: true };

    const guardarDibujo = () =>
        dibujo.post(FirmaUsuarioController.agregarPropia.url(), {
            ...opciones,
            onSuccess: () => {
                dibujo.reset();
                setLienzo((valor) => valor + 1);
            },
        });

    const guardarFoto = () =>
        foto.post(FirmaUsuarioController.agregarPropia.url(), {
            ...opciones,
            forceFormData: true,
            onSuccess: () => foto.reset(),
        });

    return (
        <div className="grid gap-4">
            <div
                role="tablist"
                aria-label="Cómo agregar la firma"
                className="inline-flex w-full rounded-lg border border-[#DCE3DF] bg-[#F6F8F7] p-1 sm:w-auto"
            >
                {(
                    [
                        ['dibujo', 'Dibujar', PenLine],
                        ['imagen', 'Subir foto', Upload],
                    ] as const
                ).map(([valor, texto, Icono]) => (
                    <button
                        key={valor}
                        type="button"
                        role="tab"
                        aria-selected={modo === valor}
                        onClick={() => setModo(valor)}
                        className={cn(
                            'inline-flex min-h-11 flex-1 items-center justify-center gap-2 rounded-md px-4 text-sm font-medium transition-colors sm:min-h-9 sm:flex-none',
                            modo === valor
                                ? 'bg-white text-[#2B2F36] shadow-sm'
                                : 'text-[#5B6B73] hover:text-[#2B2F36]',
                        )}
                    >
                        <Icono className="size-4" aria-hidden />
                        {texto}
                    </button>
                ))}
            </div>

            {modo === 'dibujo' ? (
                <div className="grid gap-3">
                    <FirmaDigital
                        key={lienzo}
                        label="Dibujá tu firma con el mouse o el dedo"
                        value={dibujo.data.dibujo}
                        onChange={(valor) => dibujo.setData('dibujo', valor)}
                    />
                    <InputError
                        message={
                            (dibujo.errors as Record<string, string>).firma ??
                            dibujo.errors.dibujo
                        }
                    />
                    <div>
                        <Button
                            type="button"
                            onClick={guardarDibujo}
                            disabled={!dibujo.data.dibujo || dibujo.processing}
                            className="min-h-11 w-full sm:w-auto"
                        >
                            {dibujo.processing ? 'Guardando…' : 'Guardar firma'}
                        </Button>
                    </div>
                </div>
            ) : (
                <div className="grid gap-3">
                    <CampoArchivo
                        label="Foto o escaneo de tu firma"
                        accept="image/png,image/jpeg"
                        formatos="PNG o JPG · hasta 2 MB. El fondo blanco se quita solo."
                        archivos={foto.data.firma ? [foto.data.firma] : []}
                        onCambiar={(archivos) =>
                            foto.setData('firma', archivos[0] ?? null)
                        }
                        subiendo={foto.processing}
                        progreso={foto.progress?.percentage ?? null}
                        error={foto.errors.firma}
                    />
                    <div>
                        <Button
                            type="button"
                            onClick={guardarFoto}
                            disabled={!foto.data.firma || foto.processing}
                            className="min-h-11 w-full sm:w-auto"
                        >
                            {foto.processing ? 'Guardando…' : 'Guardar firma'}
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}

export default function Profile({
    mustVerifyEmail,
    status,
    account,
    firmas,
    firmasMaximo,
}: {
    mustVerifyEmail: boolean;
    status?: string;
    account: AccountDetails;
    firmas: FirmaDelPerfil[];
    firmasMaximo: number;
}) {
    const { auth } = usePage<PageProps>().props;
    const [profileDirty, setProfileDirty] = useState(false);
    const avatar = useForm<{ avatar: File | null }>({ avatar: null });
    const avatarPreview = useMemo(
        () =>
            avatar.data.avatar ? URL.createObjectURL(avatar.data.avatar) : null,
        [avatar.data.avatar],
    );

    useUnsavedChanges(profileDirty);

    useEffect(
        () => () => {
            if (avatarPreview) {
                URL.revokeObjectURL(avatarPreview);
            }
        },
        [avatarPreview],
    );

    const initials = auth.user.name
        .split(' ')
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
    const isVerified = !mustVerifyEmail || auth.user.email_verified_at !== null;

    const pasos: Paso[] = [
        {
            id: 'datos',
            numero: 1,
            titulo: 'Datos personales',
            completo: auth.user.name.trim() !== '' && isVerified,
        },
        {
            id: 'foto',
            numero: 2,
            titulo: 'Foto de perfil',
            completo: Boolean(auth.user.avatar),
        },
        {
            id: 'firma',
            numero: 3,
            titulo: 'Firma electrónica',
            completo: firmas.length > 0,
        },
    ];
    const pasoCuenta: Paso = {
        id: 'cuenta',
        numero: 4,
        titulo: 'Cuenta',
        completo: true,
    };
    const completos = pasos.filter((paso) => paso.completo).length;

    const guardarAvatar = () =>
        avatar.post(ProfileController.updateAvatar.url(), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => avatar.reset(),
        });

    const quitarFirma = (firma: FirmaDelPerfil) =>
        router.delete(
            FirmaUsuarioController.borrarPropia.url({ firma: firma.id }),
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Mi perfil" />

            <div className="mx-auto grid max-w-3xl gap-5">
                <section className="rounded-xl border border-[#E1E7E3] bg-white p-4 sm:p-6">
                    <div className="flex items-center gap-4">
                        <Avatar className="size-14 shrink-0 rounded-xl sm:size-16">
                            <AvatarImage
                                src={auth.user.avatar}
                                alt={`Foto de ${auth.user.name}`}
                            />
                            <AvatarFallback className="rounded-xl bg-[#2C4A5E] text-lg font-semibold text-white">
                                {initials}
                            </AvatarFallback>
                        </Avatar>
                        <div className="min-w-0">
                            <h2 className="truncate text-xl font-semibold text-[#2B2F36]">
                                {auth.user.name}
                            </h2>
                            <p className="mt-0.5 truncate text-sm text-[#5B6B73]">
                                {auth.user.email}
                            </p>
                        </div>
                    </div>

                    <div className="mt-5">
                        <div className="flex items-center justify-between gap-3 text-xs">
                            <span className="font-medium text-[#4D5D64]">
                                Perfil
                            </span>
                            <span className="text-[#5B6B73]">
                                {completos} de {pasos.length} completos
                            </span>
                        </div>
                        <div
                            className="mt-2 h-1 overflow-hidden rounded-full bg-[#EEF2EF]"
                            role="progressbar"
                            aria-label="Perfil completo"
                            aria-valuemin={0}
                            aria-valuemax={pasos.length}
                            aria-valuenow={completos}
                        >
                            <div
                                className="h-full rounded-full bg-[#2C4A5E]/70 transition-[width] duration-300"
                                style={{
                                    width: `${(completos / pasos.length) * 100}%`,
                                }}
                            />
                        </div>
                        <nav
                            aria-label="Pasos del perfil"
                            className="mt-4 flex flex-wrap gap-x-4 gap-y-1"
                        >
                            {[...pasos, pasoCuenta].map((paso) => (
                                <a
                                    key={paso.id}
                                    href={`#${paso.id}`}
                                    className="flex min-h-11 items-center gap-2 rounded-lg px-2 text-sm text-[#2B2F36] hover:bg-[#F4F6F5]"
                                >
                                    <NumeroPaso
                                        numero={paso.numero}
                                        completo={paso.completo}
                                    />
                                    <span>{paso.titulo}</span>
                                </a>
                            ))}
                        </nav>
                    </div>
                </section>

                <BloquePerfil paso={pasos[0]}>
                    <Form
                        {...ProfileController.update.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setProfileDirty(false)}
                        className="grid gap-5"
                    >
                        {({ processing, errors, recentlySuccessful }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="name">
                                        Nombre y apellido
                                    </Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        defaultValue={auth.user.name}
                                        required
                                        autoComplete="name"
                                        className="h-11 bg-white"
                                        onChange={() => setProfileDirty(true)}
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <div className="flex items-center justify-between gap-3">
                                        <Label htmlFor="email">
                                            Correo electrónico
                                        </Label>
                                        <span
                                            className={cn(
                                                'text-xs font-medium',
                                                isVerified
                                                    ? 'text-[#39795B]'
                                                    : 'text-[#8A6A2F]',
                                            )}
                                        >
                                            {isVerified
                                                ? 'Verificado'
                                                : 'Sin verificar'}
                                        </span>
                                    </div>
                                    <Input
                                        id="email"
                                        type="email"
                                        name="email"
                                        defaultValue={auth.user.email}
                                        required
                                        autoComplete="email"
                                        className="h-11 bg-white"
                                        onChange={() => setProfileDirty(true)}
                                    />
                                    <InputError message={errors.email} />
                                </div>

                                {!isVerified && (
                                    <div className="rounded-lg border border-[#EBDDBF] bg-[#FBF7EE] p-3 text-sm text-[#2B2F36]">
                                        <Link
                                            href={send()}
                                            as="button"
                                            className="font-medium text-[#2C4A5E] underline underline-offset-4"
                                        >
                                            Reenviar correo de verificación
                                        </Link>
                                        {status ===
                                            'verification-link-sent' && (
                                            <p
                                                className="mt-1 text-[#39795B]"
                                                role="status"
                                            >
                                                Se envió un nuevo enlace.
                                            </p>
                                        )}
                                    </div>
                                )}

                                <div className="flex flex-wrap items-center gap-3">
                                    <Button
                                        disabled={processing}
                                        data-test="update-profile-button"
                                        className="min-h-11 w-full sm:w-auto"
                                    >
                                        {processing
                                            ? 'Guardando…'
                                            : 'Guardar cambios'}
                                    </Button>
                                    {recentlySuccessful && (
                                        <span
                                            className="text-sm font-medium text-[#39795B]"
                                            role="status"
                                        >
                                            Cambios guardados
                                        </span>
                                    )}
                                </div>
                            </>
                        )}
                    </Form>
                </BloquePerfil>

                <BloquePerfil paso={pasos[1]}>
                    <div className="grid gap-4 sm:grid-cols-[auto_minmax(0,1fr)] sm:items-start">
                        <Avatar className="size-20 rounded-xl">
                            <AvatarImage
                                src={avatarPreview ?? auth.user.avatar}
                                alt={`Foto de ${auth.user.name}`}
                            />
                            <AvatarFallback className="rounded-xl bg-[#EEF2EF] text-lg font-semibold text-[#4D5D64]">
                                {initials}
                            </AvatarFallback>
                        </Avatar>
                        <div className="grid gap-3">
                            <CampoArchivo
                                label={
                                    auth.user.avatar
                                        ? 'Cambiar foto'
                                        : 'Elegir foto'
                                }
                                accept="image/jpeg,image/png,image/webp"
                                formatos="JPG, PNG o WEBP · hasta 2 MB"
                                archivos={
                                    avatar.data.avatar
                                        ? [avatar.data.avatar]
                                        : []
                                }
                                onCambiar={(archivos) =>
                                    avatar.setData(
                                        'avatar',
                                        archivos[0] ?? null,
                                    )
                                }
                                subiendo={avatar.processing}
                                progreso={avatar.progress?.percentage ?? null}
                                error={avatar.errors.avatar}
                                compacto
                            />
                            <div className="flex flex-wrap gap-2">
                                {avatar.data.avatar && (
                                    <Button
                                        type="button"
                                        onClick={guardarAvatar}
                                        disabled={avatar.processing}
                                        className="min-h-11 w-full sm:w-auto"
                                    >
                                        {avatar.processing
                                            ? 'Guardando…'
                                            : 'Guardar foto'}
                                    </Button>
                                )}
                                {auth.user.avatar && !avatar.data.avatar && (
                                    <Form
                                        {...ProfileController.destroyAvatar.form()}
                                        options={{ preserveScroll: true }}
                                    >
                                        {({ processing }) => (
                                            <Button
                                                type="submit"
                                                variant="ghost"
                                                className="min-h-11 text-[#9B3D3D] hover:bg-[#9B3D3D]/10 hover:text-[#9B3D3D]"
                                                disabled={processing}
                                            >
                                                <ImageOff className="size-4" />
                                                Quitar foto
                                            </Button>
                                        )}
                                    </Form>
                                )}
                            </div>
                        </div>
                    </div>
                </BloquePerfil>

                <BloquePerfil
                    paso={pasos[2]}
                    descripcion={`Hasta ${firmasMaximo}. Se usa solo en las firmas del Servicio: actas, intervenciones y planillas de AUH y PER.`}
                >
                    <div className="grid gap-5">
                        {firmas.length > 0 && (
                            <ul className="grid gap-3 sm:grid-cols-2">
                                {firmas.map((firma, indice) => (
                                    <li
                                        key={firma.id}
                                        className="rounded-lg border border-[#E1E7E3]"
                                    >
                                        <div className="flex h-28 items-center justify-center bg-[#FAFBFA] p-3">
                                            <img
                                                src={firma.url}
                                                alt={`Tu firma ${indice + 1}`}
                                                className="max-h-24 w-auto max-w-full object-contain"
                                            />
                                        </div>
                                        <div className="flex items-center justify-between gap-2 border-t border-[#EEF2EF] px-3 py-2">
                                            <span className="text-xs text-[#5B6B73]">
                                                {firma.origen === 'dibujo'
                                                    ? 'Dibujada'
                                                    : 'Foto'}
                                                {' · '}
                                                {formatDate(firma.creadaEn)}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    quitarFirma(firma)
                                                }
                                                className="inline-flex min-h-11 items-center gap-1 rounded-md px-2 text-xs font-medium text-[#9B3D3D] hover:bg-[#9B3D3D]/10 sm:min-h-8"
                                                aria-label={`Quitar la firma ${indice + 1}`}
                                            >
                                                <Trash2
                                                    className="size-3.5"
                                                    aria-hidden
                                                />
                                                Quitar
                                            </button>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}

                        {firmas.length < firmasMaximo ? (
                            <AgregarFirma />
                        ) : (
                            <p className="text-sm text-[#5B6B73]">
                                Ya tenés {firmasMaximo} firmas guardadas. Para
                                agregar otra, quitá una.
                            </p>
                        )}
                    </div>
                </BloquePerfil>

                <BloquePerfil
                    paso={pasoCuenta}
                    descripcion="El rol lo asigna la administración."
                >
                    <dl className="grid grid-cols-2 gap-x-6 gap-y-4 sm:grid-cols-4">
                        {[
                            ['Rol', account.role ?? 'Sin rol asignado'],
                            ['Identificador', String(auth.user.id)],
                            ['Alta', formatDate(account.createdAt)],
                            [
                                'Último acceso',
                                formatDate(account.lastAccess, true),
                            ],
                        ].map(([etiqueta, valor]) => (
                            <div key={etiqueta} className="min-w-0">
                                <dt className="text-xs font-medium text-[#5B6B73]">
                                    {etiqueta}
                                </dt>
                                <dd className="mt-1 text-sm font-semibold break-words text-[#2B2F36]">
                                    {valor}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <Link
                        href={editSecurity()}
                        className="mt-5 flex min-h-11 items-center justify-between gap-3 rounded-lg border border-[#E1E7E3] px-4 py-3 text-sm hover:bg-[#F4F6F5]"
                    >
                        <span>
                            <span className="block font-medium text-[#2B2F36]">
                                Seguridad y accesos
                            </span>
                            <span className="mt-0.5 block text-xs text-[#5B6B73]">
                                Contraseña, sesiones, doble factor y llaves de
                                acceso
                            </span>
                        </span>
                        <ChevronRight
                            className="size-4 shrink-0 text-[#2C4A5E]"
                            aria-hidden
                        />
                    </Link>
                </BloquePerfil>
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Mi perfil',
            href: edit(),
        },
    ],
};
