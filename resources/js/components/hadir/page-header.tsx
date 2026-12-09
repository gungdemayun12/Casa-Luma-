import { cn } from '@/lib/utils';
import { ReactNode } from 'react';

export function PageShell({ children, className, wide = false }: { children: ReactNode; className?: string; wide?: boolean }) {
    return (
        <main
            id="konten-utama"
            className={cn(
                'mx-auto flex w-full flex-1 flex-col gap-6 px-4 pt-5 pb-16 sm:px-6 lg:px-8',
                wide ? 'max-w-[1680px]' : 'max-w-[1440px]',
                className,
            )}
        >
            {children}
        </main>
    );
}

interface PageHeaderProps {
    title: string;
    description?: string;
    eyebrow?: string;
    actions?: ReactNode;
    className?: string;
}

export function PageHeader({ title, description, eyebrow, actions, className }: PageHeaderProps) {
    return (
        <header className={cn('flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between', className)}>
            <div className="min-w-0">
                {eyebrow && <p className="mono text-muted-foreground text-[10px] font-medium tracking-[0.22em] uppercase">{eyebrow}</p>}
                <h1 className="mt-1.5 text-[26px] leading-tight font-semibold tracking-tight text-balance sm:text-[30px]">{title}</h1>
                {description && <p className="text-muted-foreground mt-1.5 max-w-2xl text-sm leading-relaxed">{description}</p>}
            </div>
            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </header>
    );
}

export function SectionHeading({
    title,
    description,
    actions,
    className,
}: {
    title: string;
    description?: string;
    actions?: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('flex flex-wrap items-start justify-between gap-3', className)}>
            <div>
                <h2 className="text-base font-semibold tracking-tight">{title}</h2>
                {description && <p className="text-muted-foreground mt-0.5 text-sm">{description}</p>}
            </div>
            {actions && <div className="flex items-center gap-2">{actions}</div>}
        </div>
    );
}
