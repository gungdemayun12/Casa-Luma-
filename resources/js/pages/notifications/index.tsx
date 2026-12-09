import { EmptyState } from '@/components/hadir/empty-state';
import { PageHeader, PageShell } from '@/components/hadir/page-header';
import { Pagination } from '@/components/hadir/pagination';
import { SectionCard } from '@/components/hadir/section-card';
import { StatCard } from '@/components/hadir/stat-card';
import { StatusBadge } from '@/components/hadir/status-badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/hadir';
import { Paginator } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Bell, BellRing, CheckCheck, ClipboardCheck, Inbox, MailOpen } from 'lucide-react';

interface Notification {
    id: string;
    title: string;
    message: string;
    url: string | null;
    kind: string;
    read_at: string | null;
    created_at: string | null;
}

const KIND_LABEL: Record<string, string> = {
    workflow: 'Alur kerja',
    correction: 'Koreksi',
    leave: 'Cuti',
    overtime: 'Lembur',
    shift_swap: 'Tukar shift',
    payroll: 'Payroll',
    system: 'Sistem',
};

function kindLabel(kind: string | null | undefined): string {
    if (!kind) return 'Sistem';
    return KIND_LABEL[kind] ?? kind.replaceAll('_', ' ');
}

export default function Notifications({ notificationHistory, unread = 0 }: { notificationHistory?: Paginator<Notification>; unread?: number }) {
    const items = Array.isArray(notificationHistory?.data) ? notificationHistory.data : [];
    const total = Number(notificationHistory?.total ?? 0);
    const safeUnread = Number(unread ?? 0);

    const markRead = (item: Notification) => {
        router.post(`/notifications/${item.id}/read`, {}, { preserveScroll: true });
    };

    const markAll = () => {
        if (safeUnread === 0) return;
        router.post('/notifications/read-all', {}, { preserveScroll: true });
    };

    const unreadOnPage = items.filter((item) => item.read_at === null).length;

    return (
        <AppLayout breadcrumbs={[{ title: 'Notifikasi', href: '/notifications' }]}>
            <Head title="Notifikasi" />
            <PageShell>
                <PageHeader
                    eyebrow="Kotak masuk"
                    title="Notifikasi"
                    description="Pemberitahuan pengajuan, persetujuan, dan perubahan penting pada akun Anda."
                    actions={
                        <Button className="min-h-11" variant="outline" onClick={markAll} disabled={safeUnread === 0}>
                            <CheckCheck /> Tandai semua dibaca
                        </Button>
                    }
                />

                <div className="grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Belum dibaca"
                        value={safeUnread}
                        icon={BellRing}
                        tone={safeUnread > 0 ? 'warning' : 'success'}
                        hint="Seluruh notifikasi"
                    />
                    <StatCard
                        label="Di halaman ini"
                        value={unreadOnPage}
                        icon={Inbox}
                        tone={unreadOnPage > 0 ? 'info' : 'neutral'}
                        hint="Belum dibaca"
                    />
                    <StatCard label="Total notifikasi" value={total} icon={Bell} hint="Sepanjang waktu" />
                </div>

                <SectionCard title="Kotak masuk" description="Klik notifikasi untuk membuka tautan terkait dan menandainya sudah dibaca." bleed>
                    {items.length === 0 ? (
                        <div className="p-5">
                            <EmptyState
                                icon={Bell}
                                title="Belum ada notifikasi"
                                description="Anda akan menerima pemberitahuan saat ada pengajuan atau keputusan yang melibatkan Anda."
                            />
                        </div>
                    ) : (
                        <ul className="divide-y">
                            {items.map((item) => {
                                const isUnread = item.read_at === null;
                                const body = (
                                    <div className="flex min-w-0 flex-1 items-start gap-3">
                                        <span
                                            className={`mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg border ${
                                                isUnread ? 'border-primary/20 bg-accent text-primary' : 'bg-muted text-muted-foreground'
                                            }`}
                                        >
                                            {isUnread ? <BellRing className="size-4" aria-hidden /> : <MailOpen className="size-4" aria-hidden />}
                                        </span>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className={`text-[13px] ${isUnread ? 'font-semibold' : 'font-medium'}`}>{item.title}</p>
                                                <StatusBadge tone={isUnread ? 'info' : 'neutral'} dot={false}>
                                                    {kindLabel(item.kind)}
                                                </StatusBadge>
                                                {isUnread && <span className="bg-primary size-1.5 rounded-full" aria-label="Belum dibaca" />}
                                            </div>
                                            {item.message && (
                                                <p className="text-muted-foreground mt-0.5 text-[12px] leading-relaxed">{item.message}</p>
                                            )}
                                            <p className="text-muted-foreground mt-1 text-[10px]">
                                                {item.created_at ? formatDateTime(item.created_at) : ''}
                                            </p>
                                        </div>
                                    </div>
                                );

                                return (
                                    <li
                                        key={item.id}
                                        className={`flex items-start justify-between gap-3 px-5 py-3.5 transition-colors ${isUnread ? 'bg-accent/30' : 'hover:bg-muted/40'}`}
                                    >
                                        {item.url ? (
                                            <Link
                                                href={`/notifications/${item.id}/read`}
                                                method="post"
                                                as="button"
                                                className="flex min-w-0 flex-1 text-left"
                                            >
                                                {body}
                                            </Link>
                                        ) : (
                                            body
                                        )}
                                        {isUnread && (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                className="shrink-0"
                                                onClick={() => markRead(item)}
                                            >
                                                <CheckCheck /> Tandai
                                            </Button>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    {notificationHistory && <Pagination paginator={notificationHistory} label="notifikasi" />}
                </SectionCard>

                <p className="text-muted-foreground inline-flex items-center gap-1.5 text-[11px]">
                    <ClipboardCheck className="size-3.5" /> Notifikasi disimpan untuk setiap alur persetujuan; menandai dibaca tidak menghapus
                    riwayat.
                </p>
            </PageShell>
        </AppLayout>
    );
}
