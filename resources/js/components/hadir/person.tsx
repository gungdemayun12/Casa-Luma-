import { initials } from '@/lib/hadir';
import { cn } from '@/lib/utils';

export function PersonAvatar({ name, className, size = 'md' }: { name: string; className?: string; size?: 'sm' | 'md' | 'lg' }) {
    const sizes = {
        sm: 'size-7 text-[10px]',
        md: 'size-9 text-xs',
        lg: 'size-12 text-sm',
    }[size];

    return (
        <span
            className={cn(
                'border-primary/15 bg-accent text-primary inline-flex shrink-0 items-center justify-center rounded-full border font-semibold',
                sizes,
                className,
            )}
            aria-hidden
        >
            {initials(name)}
        </span>
    );
}

export function PersonCell({ name, detail, avatar = true }: { name: string; detail?: string | null; avatar?: boolean }) {
    return (
        <div className="flex min-w-0 items-center gap-2.5">
            {avatar && <PersonAvatar name={name} size="sm" />}
            <div className="min-w-0">
                <p className="truncate text-[13px] font-medium">{name}</p>
                {detail && <p className="mono text-muted-foreground truncate text-[10px]">{detail}</p>}
            </div>
        </div>
    );
}
