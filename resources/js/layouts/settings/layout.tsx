import { Link } from '@inertiajs/react';
import {
    KeyRound,
    Palette,
    UserRound,
    UsersRound,
} from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { index as teamsIndex } from '@/routes/teams';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Cuenta',
        href: edit(),
        icon: UserRound,
    },
    {
        title: 'Seguridad',
        href: editSecurity(),
        icon: KeyRound,
    },
    {
        title: 'Preferencias',
        href: editAppearance(),
        icon: Palette,
    },
    {
        title: 'Equipos',
        href: teamsIndex(),
        icon: UsersRound,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <div className="account-settings-shell min-h-full bg-background px-4 py-6 text-foreground sm:px-6 sm:py-8 lg:px-10 lg:py-10">
            <div className="mx-auto max-w-[1280px]">
                <header className="mb-6 border-b border-border/70 pb-5 sm:mb-8">
                    <h1 className="text-2xl font-semibold text-foreground sm:text-3xl">
                        Mi cuenta
                    </h1>
                </header>

                <div className="mb-6 min-w-0 overflow-x-auto lg:hidden">
                    <nav
                        className="flex min-w-max gap-1 rounded-xl border border-border bg-card p-1"
                        aria-label="Secciones de mi cuenta"
                    >
                        {sidebarNavItems.map((item) => {
                            const isActive = isCurrentOrParentUrl(item.href);
                            const Icon = item.icon;

                            return (
                                <Link
                                    key={toUrl(item.href)}
                                    href={item.href}
                                    aria-current={isActive ? 'page' : undefined}
                                    className={cn(
                                        'inline-flex min-h-11 items-center gap-2 rounded-lg px-3.5 text-sm font-semibold text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground',
                                        isActive &&
                                            'bg-primary text-primary-foreground hover:bg-primary hover:text-primary-foreground',
                                    )}
                                >
                                    {Icon && (
                                        <Icon
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    )}
                                    {item.title}
                                </Link>
                            );
                        })}
                    </nav>
                </div>

                <div className="grid gap-8 lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-10">
                    <aside className="hidden lg:block">
                        <nav
                            className="sticky top-24 space-y-1 rounded-2xl border border-border bg-card p-2 shadow-sm"
                            aria-label="Secciones de mi cuenta"
                        >
                            {sidebarNavItems.map((item) => {
                                const isActive = isCurrentOrParentUrl(
                                    item.href,
                                );
                                const Icon = item.icon;

                                return (
                                    <Link
                                        key={toUrl(item.href)}
                                        href={item.href}
                                        aria-current={
                                            isActive ? 'page' : undefined
                                        }
                                        className={cn(
                                            'flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-semibold text-muted-foreground transition-colors hover:bg-accent hover:text-accent-foreground',
                                            isActive &&
                                                'bg-primary text-primary-foreground hover:bg-primary hover:text-primary-foreground',
                                        )}
                                    >
                                        {Icon && (
                                            <Icon
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        )}
                                        {item.title}
                                    </Link>
                                );
                            })}
                        </nav>
                    </aside>

                    <main className="min-w-0">
                        <section className="mx-auto max-w-5xl space-y-6">
                            {children}
                        </section>
                    </main>
                </div>
            </div>
        </div>
    );
}
