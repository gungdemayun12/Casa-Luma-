import { cn } from '@/lib/utils';
import { ReactNode } from 'react';

export function SectionCard({
    title,
    description,
    actions,
    children,
    className,
    bodyClassName,
    bleed = false,
}: {
    title?: string;
    description?: string;
    actions?: ReactNode;
    children: ReactNode;
    className?: string;
    bodyClassName?: string;
    bleed?: boolean;
}) {
    return (
        <section className={cn('surface overflow-hidden', className)}>
            {(title || actions) && (
                <div className="flex flex-wrap items-start justify-between gap-3 border-b px-5 py-4">
                    <div>
                        {title && <h2 className="text-[15px] font-semibold tracking-tight">{title}</h2>}
                        {description && <p className="text-muted-foreground mt-0.5 text-sm">{description}</p>}
                    </div>
                    {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                </div>
            )}
            <div className={cn(bleed ? '' : 'p-5', bodyClassName)}>{children}</div>
        </section>
    );
}

export function Divider({ className }: { className?: string }) {
    return <div className={cn('hairline my-4', className)} />;
}
