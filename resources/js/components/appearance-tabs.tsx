import type { LucideIcon } from 'lucide-react';
import { Monitor, Moon, Sun } from 'lucide-react';
import type { HTMLAttributes } from 'react';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

export default function AppearanceToggleTab({
    className = '',
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    const { appearance, updateAppearance } = useAppearance();

    const tabs: {
        value: Appearance;
        icon: LucideIcon;
        label: string;
        description?: string;
    }[] = [
        { value: 'light', icon: Sun, label: 'Claro' },
        { value: 'dark', icon: Moon, label: 'Oscuro' },
        {
            value: 'system',
            icon: Monitor,
            label: 'Sistema',
            description: 'Según el dispositivo',
        },
    ];

    return (
        <div
            className={cn(
                'grid w-full max-w-2xl gap-2 sm:grid-cols-3',
                className,
            )}
            role="group"
            aria-label="Modo de apariencia"
            {...props}
        >
            {tabs.map(({ value, icon: Icon, label, description }) => (
                <button
                    key={value}
                    type="button"
                    onClick={() => updateAppearance(value)}
                    aria-pressed={appearance === value}
                    className={cn(
                        'flex min-h-12 items-center gap-3 rounded-xl border px-4 py-3 text-left transition-colors',
                        appearance === value
                            ? 'border-primary/40 bg-secondary font-semibold text-secondary-foreground'
                            : 'border-border bg-surface-soft text-muted-foreground hover:border-primary/30 hover:bg-card hover:text-foreground',
                    )}
                >
                    <Icon
                        className="size-4 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    <span className="min-w-0 text-sm">
                        {label}
                        {description && (
                            <span className="block text-xs font-normal text-muted-foreground">
                                {description}
                            </span>
                        )}
                    </span>
                </button>
            ))}
        </div>
    );
}
