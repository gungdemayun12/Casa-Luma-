import { EmptyState } from '@/components/hadir/empty-state';
import { PageShell } from '@/components/hadir/page-header';
import { SectionCard } from '@/components/hadir/section-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import MobileLayout from '@/layouts/mobile-layout';
import { dayTypeLabel, formatMinutes, formatWorkDate, requestMeta } from '@/lib/hadir';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { CalendarCheck, ClipboardCheck, Clock3, FilePlus2, Info, PlaneTakeoff } from 'lucide-react';
import { useState } from 'react';

interface LeaveRequestItem {
    id: number;
    start_date: string;
    end_date: string;
    days: number;
    status: string | null;
    reason: string;
    leave_type: { id: number; name: string; color: string | null } | null;
    rejection_note: string | null;
}

interface OvertimeRequestItem {
    id: number;
    work_date: string;
    planned_minutes: number;
    approved_minutes: number | null;
    day_type: string | null;
    status: string | null;
    reason: string;
    rejection_note: string | null;
}

interface CorrectionItem {
    id: number;
    work_date: string;
    type: string | null;
    type_label: string | null;
    status: string | null;
    reason: string;
    rejection_note: string | null;
}

type Tab = 'leave' | 'overtime' | 'correction';

const TABS: { key: Tab; label: string; icon: typeof PlaneTakeoff }[] = [
    { key: 'leave', label: 'Cuti', icon: PlaneTakeoff },
    { key: 'overtime', label: 'Lembur', icon: Clock3 },
    { key: 'correction', label: 'Koreksi', icon: ClipboardCheck },
];

export default function MobileRequests({
    leaveRequests,
    overtimeRequests,
    corrections,
    leaveTypes,
    correctionWindowDays,
}: {
    leaveRequests: LeaveRequestItem[];
    overtimeRequests: OvertimeRequestItem[];
    corrections: CorrectionItem[];
    leaveTypes: { id: number; name: string; requires_attachment: boolean; is_paid: boolean }[];
    correctionWindowDays: number;
}) {
    const [tab, setTab] = useState<Tab>('leave');
    const pending = {
        leave: leaveRequests.filter((item) => item.status === 'pending').length,
        overtime: overtimeRequests.filter((item) => item.status === 'pending').length,
        correction: corrections.filter((item) => item.status === 'pending').length,
    };
    const totalPending = pending.leave + pending.overtime + pending.correction;

    return (
        <MobileLayout title="Pengajuan">
            <Head title="Pengajuan" />
            <PageShell className="gap-4 px-0 pt-0 pb-0">
                <header>
                    <p className="text-muted-foreground text-[10px] font-semibold tracking-[0.2em] uppercase">Pengajuan</p>
                    <h1 className="mt-1 text-[22px] leading-tight font-semibold tracking-tight">Cuti, lembur, koreksi</h1>
                    <p className="text-muted-foreground mt-0.5 text-[12px]">
                        {totalPending > 0 ? `${totalPending} pengajuan menunggu keputusan.` : 'Tidak ada pengajuan yang menunggu.'}
                    </p>
                </header>

                <div className="bg-muted/40 grid grid-cols-3 gap-1 rounded-xl border p-1" role="tablist" aria-label="Jenis pengajuan">
                    {TABS.map((item) => {
                        const Icon = item.icon;
                        const active = tab === item.key;
                        return (
                            <button
                                key={item.key}
                                type="button"
                                role="tab"
                                aria-selected={active}
                                onClick={() => setTab(item.key)}
                                className={cn(
                                    'flex min-h-11 flex-col items-center justify-center gap-0.5 rounded-lg text-[11px] font-medium transition-colors',
                                    active ? 'bg-card text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <Icon className="size-4" aria-hidden />
                                {item.label}
                                {pending[item.key] > 0 && (
                                    <span className="text-warning mono text-[9px] font-semibold">{pending[item.key]} menunggu</span>
                                )}
                            </button>
                        );
                    })}
                </div>

                {tab === 'leave' && (
                    <SectionCard
                        title="Cuti dan izin"
                        description={`${leaveRequests.length} pengajuan terakhir.`}
                        bleed
                        actions={
                            <Button asChild size="sm" variant="outline">
                                <Link href="/leave">
                                    <FilePlus2 /> Ajukan
                                </Link>
                            </Button>
                        }
                    >
                        {leaveRequests.length === 0 ? (
                            <div className="p-4">
                                <EmptyState
                                    icon={PlaneTakeoff}
                                    title="Belum ada pengajuan cuti"
                                    description="Ajukan cuti dari halaman cuti. Atasan dan HR akan menerima notifikasi."
                                    compact
                                />
                            </div>
                        ) : (
                            <ul className="divide-y">
                                {leaveRequests.map((item) => (
                                    <li key={item.id} className="px-4 py-3">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="text-[13px] font-medium">
                                                    {item.leave_type?.name ?? 'Cuti'} · {item.days} hari
                                                </p>
                                                <p className="text-muted-foreground mono tabular text-[11px]">
                                                    {formatWorkDate(item.start_date)} – {formatWorkDate(item.end_date)}
                                                </p>
                                            </div>
                                            <StatusBadge meta={requestMeta(item.status)} />
                                        </div>
                                        <p className="text-muted-foreground mt-1 line-clamp-2 text-[11px] leading-relaxed">{item.reason}</p>
                                        {item.rejection_note && (
                                            <p className="text-danger bg-danger-soft mt-1.5 rounded-md px-2 py-1 text-[11px]">
                                                Ditolak: {item.rejection_note}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                )}

                {tab === 'overtime' && (
                    <SectionCard
                        title="Lembur"
                        description={`${overtimeRequests.length} pengajuan terakhir.`}
                        bleed
                        actions={
                            <Button asChild size="sm" variant="outline">
                                <Link href="/overtime">
                                    <FilePlus2 /> Ajukan
                                </Link>
                            </Button>
                        }
                    >
                        {overtimeRequests.length === 0 ? (
                            <div className="p-4">
                                <EmptyState
                                    icon={Clock3}
                                    title="Belum ada pengajuan lembur"
                                    description="Lembur minimal 30 menit dan memerlukan persetujuan atasan atau HR."
                                    compact
                                />
                            </div>
                        ) : (
                            <ul className="divide-y">
                                {overtimeRequests.map((item) => (
                                    <li key={item.id} className="px-4 py-3">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <p className="text-[13px] font-medium">
                                                    {formatWorkDate(item.work_date, { weekday: 'long', day: 'numeric', month: 'long' })}
                                                </p>
                                                <p className="text-muted-foreground text-[11px]">
                                                    {dayTypeLabel(item.day_type)} · rencana {formatMinutes(item.planned_minutes)}
                                                    {item.approved_minutes !== null ? ` · disetujui ${formatMinutes(item.approved_minutes)}` : ''}
                                                </p>
                                            </div>
                                            <StatusBadge meta={requestMeta(item.status)} />
                                        </div>
                                        <p className="text-muted-foreground mt-1 line-clamp-2 text-[11px] leading-relaxed">{item.reason}</p>
                                        {item.rejection_note && (
                                            <p className="text-danger bg-danger-soft mt-1.5 rounded-md px-2 py-1 text-[11px]">
                                                Ditolak: {item.rejection_note}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                )}

                {tab === 'correction' && (
                    <SectionCard
                        title="Koreksi absensi"
                        description={`${corrections.length} pengajuan terakhir.`}
                        bleed
                        actions={
                            <Button asChild size="sm" variant="outline">
                                <Link href="/corrections">
                                    <FilePlus2 /> Ajukan
                                </Link>
                            </Button>
                        }
                    >
                        {corrections.length === 0 ? (
                            <div className="p-4">
                                <EmptyState
                                    icon={ClipboardCheck}
                                    title="Belum ada koreksi"
                                    description={`Koreksi dapat diajukan dalam ${correctionWindowDays} hari setelah tanggal kerja.`}
                                    compact
                                />
                            </div>
                        ) : (
                            <ul className="divide-y">
                                {corrections.map((item) => (
                                    <li key={item.id} className="px-4 py-3">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <p className="text-[13px] font-medium">{item.type_label ?? item.type ?? 'Koreksi'}</p>
                                                <p className="text-muted-foreground mono tabular text-[11px]">
                                                    {formatWorkDate(item.work_date, { weekday: 'long', day: 'numeric', month: 'long' })}
                                                </p>
                                            </div>
                                            <StatusBadge meta={requestMeta(item.status)} />
                                        </div>
                                        <p className="text-muted-foreground mt-1 line-clamp-2 text-[11px] leading-relaxed">{item.reason}</p>
                                        {item.rejection_note && (
                                            <p className="text-danger bg-danger-soft mt-1.5 rounded-md px-2 py-1 text-[11px]">
                                                Ditolak: {item.rejection_note}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                )}

                <SectionCard title="Ketentuan singkat">
                    <ul className="text-muted-foreground space-y-2 text-[11px] leading-relaxed">
                        <li className="flex gap-2">
                            <Info className="text-primary mt-0.5 size-3.5 shrink-0" aria-hidden />
                            Koreksi hanya dapat diajukan dalam {correctionWindowDays} hari sejak tanggal kerja dan tidak menimpa punch asli.
                        </li>
                        <li className="flex gap-2">
                            <CalendarCheck className="text-primary mt-0.5 size-3.5 shrink-0" aria-hidden />
                            {leaveTypes.length} jenis cuti aktif:{' '}
                            {leaveTypes.map((type) => `${type.name}${type.is_paid ? '' : ' (tanpa upah)'}`).join(', ')}.
                        </li>
                        <li className="flex gap-2">
                            <Clock3 className="text-primary mt-0.5 size-3.5 shrink-0" aria-hidden />
                            Lembur minimum 30 menit. Persetujuan Manager atau HR tercatat di audit log.
                        </li>
                    </ul>
                </SectionCard>

                <p className="text-muted-foreground px-1 text-[10px] leading-relaxed">
                    Formulir pengajuan membuka halaman desktop yang responsif. Anda tetap dapat mengajukan dari ponsel melalui tautan di atas.
                </p>
            </PageShell>
        </MobileLayout>
    );
}
