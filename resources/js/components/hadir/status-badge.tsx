import { StatusMeta, Tone, cn, toneClass } from '@/lib/hadir';
import { ReactNode } from 'react';

export function StatusBadge({
    meta,
    children,
    tone,
    dot = true,
    className,
}: {
    meta?: StatusMeta;
    children?: ReactNode;
    tone?: Tone;
    dot?: boolean;
    className?: string;
}) {
    const resolvedTone = tone ?? meta?.tone ?? 'neutral';
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] leading-none font-semibold whitespace-nowrap',
                toneClass(resolvedTone),
                className,
            )}
        >
            {dot && <span className="size-1.5 rounded-full bg-current opacity-80" aria-hidden />}
            {children ?? meta?.label ?? '—'}
        </span>
    );
}

export function ToneDot({ tone }: { tone: Tone }) {
    const color = {
        success: 'bg-success',
        warning: 'bg-warning',
        danger: 'bg-danger',
        info: 'bg-info',
        primary: 'bg-primary',
        neutral: 'bg-muted-foreground',
    }[tone];
    return <span className={cn('inline-block size-2 rounded-full', color)} aria-hidden />;
}
