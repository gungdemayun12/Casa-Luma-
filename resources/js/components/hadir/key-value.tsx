import { cn } from '@/lib/utils';
import { ReactNode } from 'react';

export function KeyValue({ label, value, className, mono = false }: { label: string; value: ReactNode; className?: string; mono?: boolean }) {
    return (
        <div className={cn('flex items-start justify-between gap-4 py-2', className)}>
            <dt className="text-muted-foreground text-[12px]">{label}</dt>
            <dd className={cn('text-right text-[12px] font-medium', mono && 'mono tabular')}>{value}</dd>
        </div>
    );
}

export function KeyValueList({ children, className }: { children: ReactNode; className?: string }) {
    return <dl className={cn('divide-y', className)}>{children}</dl>;
}

export function RiskFlags({ flags }: { flags: string[] }) {
    if (flags.length === 0) return <span className="text-muted-foreground text-[12px]">Tidak ada catatan risiko</span>;
    return (
        <div className="flex flex-wrap gap-1.5">
            {flags.map((flag) => (
                <span key={flag} className="border-warning/25 bg-warning-soft text-warning rounded-md border px-2 py-0.5 text-[11px] font-medium">
                    {flag.replaceAll('_', ' ')}
                </span>
            ))}
        </div>
    );
}
