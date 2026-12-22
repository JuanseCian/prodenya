import { Form, Head } from '@inertiajs/react';
import {
    index as confirmOptions,
    store as confirmStore,
} from '@/actions/Laravel/Passkeys/Http/Controllers/PasskeyConfirmationController';
import InputError from '@/components/input-error';
import PasskeyVerify from '@/components/passkey-verify';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

export default function ConfirmPassword() {
    return (
        <>
            <Head title="Confirmar identidad" />

            <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-sm">
                <div className="border-b border-border/80 px-4 py-4 sm:px-6">
                    <h2 className="text-base font-semibold text-card-foreground sm:text-lg">
                        Confirmá tu identidad
                    </h2>
                    <p className="mt-1 text-sm leading-6 text-muted-foreground">
                        Esta acción requiere confirmar tu contraseña.
                    </p>
                </div>

                <div className="space-y-6 px-4 py-5 sm:px-6 sm:py-6">
                    <PasskeyVerify
                        routes={{
                            options: confirmOptions(),
                            submit: confirmStore(),
                        }}
                        label="Confirmar con huella o rostro"
                        loadingLabel="Esperando confirmación..."
                        separator="O ingresá tu contraseña"
                        buttonClassName="h-11 rounded-xl"
                    />

                    <Form {...store.form()} resetOnSuccess={['password']}>
                        {({ processing, errors }) => (
                            <div className="space-y-5">
                                <div className="grid gap-2">
                                    <Label htmlFor="password">
                                        Contraseña actual
                                    </Label>
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        placeholder="Ingresá tu contraseña"
                                        autoComplete="current-password"
                                        autoFocus
                                        className="h-11 rounded-xl bg-background"
                                    />
                                    <InputError message={errors.password} />
                                </div>

                                <Button
                                    className="h-11 w-full rounded-xl"
                                    disabled={processing}
                                    data-test="confirm-password-button"
                                >
                                    {processing && <Spinner />}
                                    Confirmar identidad
                                </Button>
                            </div>
                        )}
                    </Form>
                </div>
            </section>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Confirmar identidad',
    description:
        'Verificá tu identidad para continuar con una acción protegida.',
};
