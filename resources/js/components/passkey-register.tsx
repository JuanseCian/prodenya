import { usePasskeyRegister } from '@laravel/passkeys/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    onSuccess: () => void;
};

export function getDefaultPasskeyName(): string {
    const ua = navigator.userAgent;

    const browser = [
        { pattern: /Edg|Edge/, name: 'Edge' },
        { pattern: /OPR|Opera|OPiOS/, name: 'Opera' },
        { pattern: /Firefox|FxiOS/, name: 'Firefox' },
        { pattern: /Chrome|CriOS/, name: 'Chrome' },
        { pattern: /Safari/, name: 'Safari' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    const os = [
        { pattern: /iPhone/, name: 'iPhone' },
        { pattern: /iPad|Macintosh(?=.*Mobile)/, name: 'iPad' },
        { pattern: /Android/, name: 'Android' },
        { pattern: /Mac/, name: 'Mac' },
        { pattern: /Windows/, name: 'Windows' },
    ].find(({ pattern }) => pattern.test(ua))?.name;

    return [browser, os].filter(Boolean).join(' en ') || '';
}

export default function PasskeyRegistration({ onSuccess }: Props) {
    const [name, setName] = useState(getDefaultPasskeyName);

    const [showForm, setShowForm] = useState(false);
    const { register, isLoading, error, isSupported } = usePasskeyRegister({
        onSuccess: () => {
            setName('');
            setShowForm(false);
            onSuccess();
        },
    });

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();

        if (!name.trim()) {
            return;
        }

        await register(name);
    };

    const handleCancel = () => {
        setShowForm(false);
        setName('');
    };

    if (!isSupported) {
        return (
            <div className="text-sm text-muted-foreground">
                Este navegador no admite llaves de acceso.
            </div>
        );
    }

    if (!showForm) {
        return (
            <Button
                variant="outline"
                className="min-h-11 w-full sm:w-auto"
                onClick={() => setShowForm(true)}
            >
                Agregar llave de acceso
            </Button>
        );
    }

    return (
        <form
            onSubmit={handleSubmit}
            className="space-y-4 rounded-xl border border-border bg-background p-4"
        >
            <div className="grid gap-2">
                <Label htmlFor="passkey-name">Nombre de la llave</Label>
                <Input
                    id="passkey-name"
                    type="text"
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    placeholder="Ej.: notebook del trabajo, teléfono"
                    className="block h-11 w-full"
                    autoFocus
                />
            </div>

            {error && <InputError message={error} />}

            <div className="flex flex-col gap-2 sm:flex-row">
                <Button
                    type="submit"
                    className="min-h-11"
                    disabled={isLoading || !name.trim()}
                >
                    {isLoading ? 'Registrando...' : 'Registrar llave de acceso'}
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    className="min-h-11"
                    onClick={handleCancel}
                >
                    Cancelar
                </Button>
            </div>
        </form>
    );
}
