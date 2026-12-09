import { StatusBadge } from '@/components/hadir/status-badge';
import { formatTime, trustMeta } from '@/lib/hadir';
import { cn } from '@/lib/utils';
import { LogIn, LogOut, MapPin, ShieldCheck } from 'lucide-react';

export interface TimelinePunch {
    id: number | string;
    type: string;
    punched_at: string;
    trust_level?: string | null;
    distance_m?: number | null;
    source?: string | null;
    selfie_url?: string | null;
    risk_flags?: string[];
}

export function TimeRail({ punches, className }: { punches: TimelinePunch[]; className?: string }) {
    if (punches.length === 0) {
        return (
            <p className="text-muted-foreground rounded-xl border border-dashed px-4 py-6 text-center text-[12px]">Belum ada punch pada hari ini.</p>
        );
    }

    return (
        <ol className={cn('relative space-y-0', className)}>
            <span className="bg-border absolute top-3 bottom-3 left-[15px] w-px" aria-hidden />
            {punches.map((punch, index) => {
                const isIn = punch.type === 'in';
                const trust = trustMeta(punch.trust_level);
                return (
                    <li key={punch.id} className="relative flex gap-3 py-2.5">
                        <span
                            className={cn(
                                'relative z-10 mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full border',
                                isIn ? 'border-success/30 bg-success-soft text-success' : 'border-info/30 bg-info-soft text-info',
                            )}
                        >
                            {isIn ? <LogIn className="size-3.5" aria-hidden /> : <LogOut className="size-3.5" aria-hidden />}
                        </span>
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <p className="mono tabular text-sm font-semibold">{formatTime(punch.punched_at)}</p>
                                <span className="text-muted-foreground text-[11px] font-medium">{isIn ? 'Absen masuk' : 'Absen pulang'}</span>
                                <span className="text-muted-foreground text-[10px]">#{index + 1}</span>
                                {punch.trust_level && <StatusBadge meta={trust} />}
                            </div>
                            <div className="text-muted-foreground mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px]">
                                {punch.distance_m !== null && punch.distance_m !== undefined && (
                                    <span className="inline-flex items-center gap-1">
                                        <MapPin className="size-3" aria-hidden />
                                        {Math.round(Number(punch.distance_m))} m dari lokasi
                                    </span>
                                )}
                                {punch.source && <span className="uppercase">{punch.source}</span>}
                                {punch.risk_flags && punch.risk_flags.length > 0 && (
                                    <span className="text-warning inline-flex items-center gap-1">
                                        <ShieldCheck className="size-3" aria-hidden />
                                        {punch.risk_flags.length} catatan risiko
                                    </span>
                                )}
                            </div>
                        </div>
                        {punch.selfie_url && (
                            <a href={punch.selfie_url} target="_blank" rel="noreferrer" className="shrink-0 overflow-hidden rounded-lg border">
                                <img src={punch.selfie_url} alt="Selfie absensi" className="size-11 object-cover" loading="lazy" />
                            </a>
                        )}
                    </li>
                );
            })}
        </ol>
    );
}

export function TimeReadout({ label, value, tone = 'default' }: { label: string; value: string; tone?: 'default' | 'muted' }) {
    return (
        <div>
            <p className="text-muted-foreground text-[10px] font-semibold tracking-[0.16em] uppercase">{label}</p>
            <p className={cn('mono tabular mt-1 text-lg leading-none font-semibold', tone === 'muted' && 'text-muted-foreground')}>{value}</p>
        </div>
    );
}
