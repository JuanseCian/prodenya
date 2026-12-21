import { usePasskeyRegister } from '@laravel/passkeys/react';
import { useState } from 'react';
import { getDefaultPasskeyName } from '@/components/passkey-register';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import security from '@/routes/security';

type Props = {
    enabled: boolean;
    passwordConfirmed: boolean;
};

export default function PasskeyOnboardingModal({
    enabled,
    passwordConfirmed,
}: Props) {
    const [isOpen, setIsOpen] = useState(enabled);
    const [isComplete, setIsComplete] = useState(false);
    const { register, isLoading, error, isSupported } = usePasskeyRegister({
        onSuccess: () => setIsComplete(true),
    });

    const dismiss = () => {
        setIsOpen(false);
    };

    const handleOpenChange = (nextOpen: boolean) => {
        if (nextOpen) {
            setIsOpen(true);

            return;
        }

        if (isLoading) {
            return;
        }

        if (isComplete) {
            setIsOpen(false);

            return;
        }

        dismiss();
    };

    const handleRegister = async () => {
        if (!passwordConfirmed) {
            window.location.assign(security.edit.url());

            return;
        }

        await register(getDefaultPasskeyName());
    };

    if (!enabled || !isSupported) {
        return null;
    }

    return (
        <Dialog open={isOpen} onOpenChange={handleOpenChange}>
            <DialogContent
                className="max-w-[min(28rem,calc(100%-2rem))] gap-0 overflow-hidden rounded-2xl border-border bg-card p-0 text-foreground shadow-lg sm:max-w-[28rem]"
                onEscapeKeyDown={(event) => {
                    if (isLoading) {
                        event.preventDefault();
                    }
                }}
                onPointerDownOutside={(event) => {
                    if (isLoading) {
                        event.preventDefault();
                    }
                }}
            >
                <div className="px-5 pt-6 pb-5 sm:px-6">
                    <DialogHeader className="gap-2 text-left">
                        <DialogTitle className="text-lg font-semibold text-foreground">
                            {isComplete
                                ? 'Llave de acceso activada'
                                : 'Activar llave de acceso'}
                        </DialogTitle>
                        <DialogDescription className="text-sm leading-6 text-muted-foreground">
                            {isComplete
                                ? 'Ya podés ingresar con este dispositivo sin escribir la contraseña.'
                                : 'Ingresá con la huella, el rostro o el bloqueo de este dispositivo, sin escribir la contraseña.'}
                        </DialogDescription>
                    </DialogHeader>

                    {!isComplete && (
                        <>
                            <p className="mt-3 text-sm leading-6 text-muted-foreground">
                                También podés hacerlo desde{' '}
                                <a
                                    href={security.edit.url()}
                                    className="font-semibold text-primary underline underline-offset-4"
                                >
                                    Mi cuenta → Seguridad
                                </a>
                                .
                            </p>

                            {error && (
                                <div
                                    className="mt-4 rounded-xl border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm leading-6 text-destructive"
                                    role="alert"
                                >
                                    No se pudo registrar la llave de acceso.
                                    Revisá el aviso del dispositivo e intentá
                                    de nuevo.
                                </div>
                            )}
                        </>
                    )}
                </div>

                <DialogFooter className="gap-2 border-t border-border bg-muted px-5 py-4 sm:flex-row sm:items-center sm:justify-end sm:px-6">
                    {isComplete ? (
                        <Button
                            type="button"
                            className="min-h-11 w-full rounded-lg px-5 sm:w-auto"
                            onClick={() => setIsOpen(false)}
                        >
                            Continuar
                        </Button>
                    ) : (
                        <>
                            <Button
                                type="button"
                                variant="ghost"
                                className="order-2 min-h-11 w-full rounded-lg px-4 sm:order-1 sm:w-auto"
                                onClick={dismiss}
                                disabled={isLoading}
                            >
                                Ahora no
                            </Button>
                            <Button
                                type="button"
                                className="order-1 min-h-11 w-full rounded-lg px-5 sm:order-2 sm:w-auto"
                                onClick={handleRegister}
                                disabled={isLoading}
                            >
                                {isLoading
                                    ? 'Registrando...'
                                    : 'Activar llave de acceso'}
                            </Button>
                        </>
                    )}
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
