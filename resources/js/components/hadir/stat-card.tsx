import { Tone, cn, toneClass } from '@/lib/hadir';
import { LucideIcon } from 'lucide-react';
import { ReactNode } from 'react';

export function StatCard({
    label,
    value,
    hint,
    icon: Icon,
    tone = 'primary',
    footnote,
    className,
}: {
    label: string;
    value: ReactNode;
    hint?: string;
    icon?: LucideIcon;
    tone?: Tone;
    footnote?: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('surface group relative p-5', className)}>
            <div className="flex items-start justify-between gap-3">
                <p className="text-muted-foreground text-[12px] font-medium tracking-wide">{label}</p>
                {Icon && (
                    <span className={cn('flex size-8 items-center justify-center rounded-lg border', toneClass(tone))}>
                        <Icon className="size-4" aria-hidden />
                    </span>
                )}
            </div>
            <p className="mono tabular mt-4 text-[30px] leading-none font-semibold tracking-tight">{value}</p>
            {hint && <p className="text-muted-foreground mt-2 text-[12px]">{hint}</p>}
            {footnote && <div className="text-muted-foreground mt-3 border-t pt-2.5 text-[11px]">{footnote}</div>}
        </div>
    );
}

export function TinyStat({ label, value, tone = 'neutral' }: { label: string; value: ReactNode; tone?: Tone }) {
    return (
        <div className={cn('rounded-xl border px-3 py-2.5', toneClass(tone))}>
            <p className="text-[10px] font-semibold tracking-[0.14em] uppercase opacity-80">{label}</p>
            <p className="mono tabular mt-1 text-xl leading-none font-semibold">{value}</p>
        </div>
    );
}
