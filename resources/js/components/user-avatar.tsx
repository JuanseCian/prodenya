import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { cn } from '@/lib/utils';

/** Iniciales de un nombre ("María López" → "ML"), usadas cuando no hay foto. */
export function initials(name: string | null | undefined): string {
    return (name ?? '')
        .replace(',', ' ')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase())
        .join('');
}

type UserAvatarProps = {
    name: string | null | undefined;
    src?: string | null;
    className?: string;
    fallbackClassName?: string;
};

/** Foto de perfil de un usuario, con sus iniciales mientras carga o si no tiene foto. */
export function UserAvatar({
    name,
    src,
    className,
    fallbackClassName,
}: UserAvatarProps) {
    return (
        <Avatar className={cn('size-8 bg-[#DDEBE1]', className)}>
            {src && (
                <AvatarImage
                    src={src}
                    alt={name ?? 'Usuario'}
                    className="object-cover"
                />
            )}
            <AvatarFallback
                className={cn(
                    'bg-[#DDEBE1] text-[11px] font-bold text-[#41634A]',
                    fallbackClassName,
                )}
            >
                {initials(name) || '?'}
            </AvatarFallback>
        </Avatar>
    );
}
