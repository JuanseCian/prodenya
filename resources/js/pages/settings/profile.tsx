import { Form, Head, Link, usePage } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import {
    Camera,
    Check,
    ChevronRight,
    ImageOff,
    Mail,
    PenLine,
    ShieldCheck,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import FirmaUsuarioController from '@/actions/App/Http/Controllers/FirmaUsuarioController';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import InputError from '@/components/input-error';
import SettingsSection from '@/components/settings-section';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { propia as urlFirmaPropia } from '@/routes/firma';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { send } from '@/routes/verification';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

type FirmaGuardada = {
    existe: boolean;
    actualizadaEn: string | null;
};

type AccountDetails = {
    team: string | null;
    role: string | null;
    createdAt: string | null;
    lastAccess: string | null;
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

function AccountFact({ label, value }: { label: string; value: string }) {
    return (
        <div className="min-w-0 rounded-xl border border-border bg-surface-soft p-3.5">
            <dt className="text-xs font-semibold text-muted-foreground">
                {label}
            </dt>
            <dd className="mt-1 text-sm font-semibold break-words text-foreground">
                {value}
            </dd>
        </div>
    );
}

function QuickLink({
    href,
    title,
    description,
}: {
    href: NonNullable<InertiaLinkProps['href']>;
    title: string;
    description: string;
}) {
    return (
        <Link
            href={href}
            className="flex min-h-11 items-center justify-between gap-3 rounded-xl border border-border bg-surface-soft p-4 transition-colors hover:border-primary/35 hover:bg-accent"
        >
            <span className="min-w-0">
                <span className="block text-sm font-semibold text-foreground">
                    {title}
                </span>
                <span className="mt-1 block text-xs leading-5 text-muted-foreground">
                    {description}
                </span>
            </span>
            <ChevronRight
                className="size-4 shrink-0 text-primary"
                aria-hidden="true"
            />
        </Link>
    );
}

export default function Profile({
    mustVerifyEmail,
    status,
    account,
    firma,
}: {
    mustVerifyEmail: boolean;
    status?: string;
    account: AccountDetails;
    firma: FirmaGuardada;
}) {
    const { auth } = usePage<PageProps>().props;
    const [avatarPreview, setAvatarPreview] = useState<string | null>(null);
    const [firmaPreview, setFirmaPreview] = useState<string | null>(null);
    const [profileDirty, setProfileDirty] = useState(false);

    useUnsavedChanges(profileDirty);

    useEffect(() => {
        return () => {
            if (avatarPreview?.startsWith('blob:')) {
                URL.revokeObjectURL(avatarPreview);
            }

            if (firmaPreview?.startsWith('blob:')) {
                URL.revokeObjectURL(firmaPreview);
            }
        };
    }, [avatarPreview, firmaPreview]);

    const initials = auth.user.name
        .split(' ')
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
    const isVerified = !mustVerifyEmail || auth.user.email_verified_at !== null;

    return (
        <>
            <Head title="Mi perfil" />

            <div className="space-y-6 sm:space-y-8">
                <section className="rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex min-w-0 items-center gap-4">
                            <Avatar className="size-16 shrink-0 rounded-xl sm:size-20">
                                <AvatarImage
                                    src={auth.user.avatar}
                                    alt={`Foto de ${auth.user.name}`}
                                />
                                <AvatarFallback className="rounded-xl bg-brand-strong text-xl font-semibold text-white">
                                    {initials}
                                </AvatarFallback>
                            </Avatar>
                            <div className="min-w-0">
                                <h2 className="truncate text-xl font-semibold text-foreground sm:text-2xl">
                                    {auth.user.name}
                                </h2>
                                <p className="mt-1 flex min-w-0 items-center gap-2 text-sm text-muted-foreground">
                                    <Mail
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span className="truncate">
                                        {auth.user.email}
                                    </span>
                                </p>
                            </div>
                        </div>
                        <Button
                            asChild
                            variant="outline"
                            className="min-h-11 w-full sm:w-auto"
                        >
                            <Link href={editSecurity()}>
                                <ShieldCheck
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Revisar seguridad
                            </Link>
                        </Button>
                    </div>
                </section>

                <SettingsSection title="Información personal">
                    <div className="grid gap-8 xl:grid-cols-[minmax(0,1fr)_18rem]">
                        <Form
                            {...ProfileController.update.form()}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setProfileDirty(false)}
                            className="order-2 space-y-5 xl:order-1"
                        >
                            {({ processing, errors, recentlySuccessful }) => (
                                <>
                                    <div className="grid gap-5 sm:grid-cols-2">
                                        <div className="grid gap-2 sm:col-span-2">
                                            <Label htmlFor="name">
                                                Nombre y apellido
                                            </Label>
                                            <Input
                                                id="name"
                                                name="name"
                                                defaultValue={auth.user.name}
                                                required
                                                autoComplete="name"
                                                className="h-11 bg-background"
                                                onChange={() =>
                                                    setProfileDirty(true)
                                                }
                                            />
                                            <InputError message={errors.name} />
                                        </div>
                                        <div className="grid gap-2 sm:col-span-2">
                                            <div className="flex items-center justify-between gap-3">
                                                <Label htmlFor="email">
                                                    Correo electrónico
                                                </Label>
                                                {isVerified ? (
                                                    <span className="inline-flex items-center gap-1 text-xs font-semibold text-success">
                                                        <Check className="size-3.5" />
                                                        Verificado
                                                    </span>
                                                ) : (
                                                    <span className="text-xs font-semibold text-warning">
                                                        Pendiente de
                                                        verificación
                                                    </span>
                                                )}
                                            </div>
                                            <Input
                                                id="email"
                                                type="email"
                                                name="email"
                                                defaultValue={auth.user.email}
                                                required
                                                autoComplete="email"
                                                className="h-11 bg-background"
                                                onChange={() =>
                                                    setProfileDirty(true)
                                                }
                                            />
                                            <InputError
                                                message={errors.email}
                                            />
                                        </div>
                                    </div>

                                    {mustVerifyEmail &&
                                        auth.user.email_verified_at ===
                                            null && (
                                            <div className="rounded-2xl border border-warning/30 bg-warning/10 p-4 text-sm leading-6 text-foreground">
                                                <p>
                                                    Tu correo todavía no está
                                                    verificado.
                                                </p>
                                                <Link
                                                    href={send()}
                                                    as="button"
                                                    className="mt-2 font-semibold text-primary underline underline-offset-4"
                                                >
                                                    Reenviar correo de
                                                    verificación
                                                </Link>
                                                {status ===
                                                    'verification-link-sent' && (
                                                    <p
                                                        className="mt-2 font-medium text-success"
                                                        role="status"
                                                    >
                                                        Se envió un nuevo enlace
                                                        de verificación.
                                                    </p>
                                                )}
                                            </div>
                                        )}

                                    <div className="flex flex-wrap items-center gap-3 border-t border-border pt-5">
                                        <Button
                                            disabled={processing}
                                            data-test="update-profile-button"
                                            className="min-h-11 w-full sm:w-auto"
                                        >
                                            {processing
                                                ? 'Guardando...'
                                                : 'Guardar cambios'}
                                        </Button>
                                        {recentlySuccessful && (
                                            <span
                                                className="flex items-center gap-1 text-sm font-medium text-success"
                                                role="status"
                                            >
                                                <Check className="size-4" />
                                                Cambios guardados
                                            </span>
                                        )}
                                    </div>
                                </>
                            )}
                        </Form>

                        <div className="order-1 xl:order-2">
                            <div className="rounded-2xl border border-border bg-surface-soft p-4">
                                <div className="flex items-center gap-3">
                                    <Avatar className="size-12 rounded-xl">
                                        <AvatarImage
                                            src={
                                                avatarPreview ??
                                                auth.user.avatar
                                            }
                                            alt={`Foto de ${auth.user.name}`}
                                        />
                                        <AvatarFallback className="rounded-xl bg-secondary font-semibold text-secondary-foreground">
                                            {initials}
                                        </AvatarFallback>
                                    </Avatar>
                                    <div className="min-w-0">
                                        <p className="text-sm font-semibold text-foreground">
                                            Foto de perfil
                                        </p>
                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                            JPG, PNG o WEBP · máximo 2 MB
                                        </p>
                                    </div>
                                </div>

                                <Form
                                    {...ProfileController.updateAvatar.form()}
                                    encType="multipart/form-data"
                                    options={{ preserveScroll: true }}
                                    className="mt-4"
                                >
                                    {({ processing, errors }) => (
                                        <>
                                            <Label
                                                htmlFor="avatar"
                                                className="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-xl border border-input bg-background px-3 text-sm font-semibold text-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
                                            >
                                                <Camera className="size-4" />
                                                Elegir imagen
                                            </Label>
                                            <input
                                                id="avatar"
                                                name="avatar"
                                                type="file"
                                                accept="image/jpeg,image/png,image/webp"
                                                className="sr-only"
                                                disabled={processing}
                                                onChange={(event) => {
                                                    const file =
                                                        event.target.files?.[0];
                                                    setAvatarPreview(
                                                        file
                                                            ? URL.createObjectURL(
                                                                  file,
                                                              )
                                                            : null,
                                                    );
                                                }}
                                            />
                                            <Button
                                                type="submit"
                                                className="mt-2 min-h-11 w-full rounded-xl"
                                                disabled={processing}
                                            >
                                                {processing
                                                    ? 'Guardando...'
                                                    : 'Guardar foto'}
                                            </Button>
                                            <InputError
                                                className="mt-2"
                                                message={errors.avatar}
                                            />
                                        </>
                                    )}
                                </Form>

                                {auth.user.avatar && (
                                    <Form
                                        {...ProfileController.destroyAvatar.form()}
                                        options={{ preserveScroll: true }}
                                        className="mt-2"
                                    >
                                        {({ processing }) => (
                                            <Button
                                                type="submit"
                                                variant="ghost"
                                                className="min-h-11 w-full rounded-xl text-destructive hover:bg-destructive/10 hover:text-destructive"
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
                </SettingsSection>

                <SettingsSection
                    title="Firma electrónica"
                    description="Se usa solo en las firmas del Servicio: actas, intervenciones y planillas de AUH y PER."
                >
                    <div className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,18rem)] sm:items-start">
                        <div className="flex min-h-32 items-center justify-center rounded-xl border border-dashed border-border bg-surface-soft p-3">
                            {firmaPreview || firma.existe ? (
                                <img
                                    src={
                                        firmaPreview ??
                                        urlFirmaPropia.url({
                                            query: {
                                                v: firma.actualizadaEn ?? '',
                                            },
                                        })
                                    }
                                    alt="Tu firma guardada"
                                    className="max-h-28 w-auto max-w-full object-contain"
                                />
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Todavía no guardaste tu firma.
                                </p>
                            )}
                        </div>

                        <div>
                            <Form
                                {...FirmaUsuarioController.actualizarPropia.form()}
                                encType="multipart/form-data"
                                options={{ preserveScroll: true }}
                                onSuccess={() => setFirmaPreview(null)}
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <Label
                                            htmlFor="firma"
                                            className="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-xl border border-input bg-background px-3 text-sm font-semibold text-foreground transition-colors hover:bg-accent hover:text-accent-foreground"
                                        >
                                            <PenLine className="size-4" />
                                            {firma.existe
                                                ? 'Reemplazar imagen'
                                                : 'Elegir imagen'}
                                        </Label>
                                        <input
                                            id="firma"
                                            name="firma"
                                            type="file"
                                            accept="image/png,image/jpeg"
                                            className="sr-only"
                                            disabled={processing}
                                            onChange={(event) => {
                                                const file =
                                                    event.target.files?.[0];
                                                setFirmaPreview(
                                                    file
                                                        ? URL.createObjectURL(
                                                              file,
                                                          )
                                                        : null,
                                                );
                                            }}
                                        />
                                        <p className="mt-1.5 text-xs text-muted-foreground">
                                            PNG o JPG · máximo 2 MB. El fondo
                                            blanco se quita solo.
                                        </p>
                                        {firmaPreview && (
                                            <Button
                                                type="submit"
                                                className="mt-2 min-h-11 w-full rounded-xl"
                                                disabled={processing}
                                            >
                                                {processing
                                                    ? 'Guardando...'
                                                    : 'Guardar firma'}
                                            </Button>
                                        )}
                                        <InputError
                                            className="mt-2"
                                            message={errors.firma}
                                        />
                                    </>
                                )}
                            </Form>

                            {firma.existe && !firmaPreview && (
                                <Form
                                    {...FirmaUsuarioController.borrarPropia.form()}
                                    options={{ preserveScroll: true }}
                                    className="mt-2"
                                >
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            variant="ghost"
                                            className="min-h-11 w-full rounded-xl text-destructive hover:bg-destructive/10 hover:text-destructive"
                                            disabled={processing}
                                        >
                                            <ImageOff className="size-4" />
                                            Quitar firma
                                        </Button>
                                    )}
                                </Form>
                            )}
                        </div>
                    </div>
                </SettingsSection>

                <SettingsSection
                    title="Datos de la cuenta"
                    description="El equipo y el rol los asigna la administración."
                >
                    <dl className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                        <AccountFact
                            label="Equipo"
                            value={account.team ?? 'Sin equipo asignado'}
                        />
                        <AccountFact
                            label="Rol"
                            value={account.role ?? 'Sin rol asignado'}
                        />
                        <AccountFact
                            label="Identificador"
                            value={String(auth.user.id)}
                        />
                        <AccountFact
                            label="Alta"
                            value={formatDate(account.createdAt)}
                        />
                        <AccountFact
                            label="Último acceso"
                            value={formatDate(account.lastAccess, true)}
                        />
                    </dl>
                </SettingsSection>

                <SettingsSection title="Otras opciones">
                    <div className="grid gap-3 md:grid-cols-2">
                        <QuickLink
                            href={editSecurity()}
                            title="Seguridad y accesos"
                            description="Contraseña, sesiones activas, 2FA y llaves de acceso."
                        />
                    </div>
                </SettingsSection>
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
