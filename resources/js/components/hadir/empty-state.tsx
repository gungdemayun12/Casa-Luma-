import { cn } from '@/lib/utils';
import { LucideIcon } from 'lucide-react';
import { ReactNode } from 'react';

export function EmptyState({
    icon: Icon,
    title,
    description,
    action,
    className,
    compact = false,
}: {
    icon?: LucideIcon;
    title: string;
    description?: string;
    action?: ReactNode;
    className?: string;
    compact?: boolean;
}) {
    return (
        <div
            className={cn(
                'bg-muted/30 flex flex-col items-center justify-center rounded-xl border border-dashed text-center',
                compact ? 'px-4 py-8' : 'px-6 py-14',
                className,
            )}
        >
            {Icon && (
                <span className="bg-card text-muted-foreground mb-3 flex size-11 items-center justify-center rounded-full border">
                    <Icon className="size-5" aria-hidden />
                </span>
            )}
            <p className="text-sm font-semibold">{title}</p>
            {description && <p className="text-muted-foreground mt-1 max-w-sm text-[13px] leading-relaxed">{description}</p>}
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}
