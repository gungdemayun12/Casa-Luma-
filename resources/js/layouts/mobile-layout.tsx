import AppLogo from '@/components/app-logo';
import { FlashToasts } from '@/components/hadir/flash-toasts';
import { useClock } from '@/hooks/use-clock';
import { companyTimezone } from '@/lib/hadir';
import { cn } from '@/lib/utils';
import { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Bell, CalendarClock, ClipboardList, Home, Moon, Sun, UserRound } from 'lucide-react';
import { ReactNode, useEffect, useState } from 'react';

const TABS = [
    { title: 'Beranda', url: '/m', icon: Home, exact: true },
    { title: 'Riwayat', url: '/m/history', icon: CalendarClock },
    { title: 'Pengajuan', url: '/m/requests', icon: ClipboardList },
    { title: 'Profil', url: '/m/profile', icon: UserRound },
];

function isActive(current: string, url: string, exact?: boolean): boolean {
    const path = current.split('?')[0];
    return exact ? path === url : path === url || path.startsWith(`${url}/`);
}

function ThemeToggle() {
    const [dark, setDark] = useState(false);

    useEffect(() => {
        setDark(document.documentElement.classList.contains('dark'));
    }, []);

    const toggle = () => {
        const next = !dark;
        setDark(next);
        document.documentElement.classList.toggle('dark', next);
        localStorage.setItem('appearance', next ? 'dark' : 'light');
    };

    return (
        <button
            type="button"
            onClick={toggle}
            className="bg-card text-muted-foreground hover:bg-accent hover:text-accent-foreground flex size-10 items-center justify-center rounded-full border transition-colors"
            aria-label={dark ? 'Aktifkan tema terang' : 'Aktifkan tema gelap'}
        >
            {dark ? <Sun className="size-4" /> : <Moon className="size-4" />}
        </button>
    );
}

export default function MobileLayout({ children, title }: { children: ReactNode; title?: string }) {
    const page = usePage<SharedData & { url: string }>();
    const { time, date } = useClock(1000);
    const { unreadNotifications } = page.props;
    const url = page.url;

    return (
        <div className="bg-background flex min-h-dvh flex-col">
            <header className="bg-background/90 sticky top-0 z-40 border-b backdrop-blur">
                <div className="mx-auto flex w-full max-w-2xl items-center justify-between gap-3 px-4 py-3 pt-[max(0.75rem,env(safe-area-inset-top))]">
                    <div className="min-w-0">
                        <Link
                            href="/m"
                            className="inline-flex min-h-11 items-center rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current"
                        >
                            <AppLogo compact />
                        </Link>
                        <p className="mono text-muted-foreground tabular text-[10px]">
                            {time} · {date}
                            <span className="text-muted-foreground/70"> {companyTimezone()}</span>
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Link
                            href="/notifications"
                            aria-label={`Notifikasi${unreadNotifications ? `, ${unreadNotifications} belum dibaca` : ''}`}
                            className="bg-card text-muted-foreground hover:bg-accent hover:text-accent-foreground relative flex size-10 items-center justify-center rounded-full border transition-colors"
                        >
                            <Bell className="size-4" aria-hidden />
                            {unreadNotifications > 0 && (
                                <span className="mono bg-danger text-danger-foreground absolute top-0.5 right-0.5 flex min-w-4 items-center justify-center rounded-full px-1 text-[8px] leading-4 font-bold">
                                    {unreadNotifications > 9 ? '9+' : unreadNotifications}
                                </span>
                            )}
                        </Link>
                        <ThemeToggle />
                        <Link
                            href="/dashboard"
                            className="bg-card text-muted-foreground hover:bg-accent hover:text-accent-foreground flex h-10 items-center rounded-full border px-3 text-[11px] font-medium transition-colors"
                        >
                            Desktop
                        </Link>
                    </div>
                </div>
            </header>

            <main id="konten-utama" className="mx-auto w-full max-w-2xl flex-1 px-4 pt-4 pb-[calc(6.5rem+env(safe-area-inset-bottom))]">
                {title && <h1 className="sr-only">{title}</h1>}
                {children}
            </main>

            <nav
                className="bg-background/95 fixed inset-x-0 bottom-0 z-40 border-t backdrop-blur"
                aria-label="Navigasi aplikasi"
                style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
            >
                <div className="mx-auto grid w-full max-w-2xl grid-cols-4">
                    {TABS.map((tab) => {
                        const active = isActive(url, tab.url, tab.exact);
                        const Icon = tab.icon;
                        return (
                            <Link
                                key={tab.url}
                                href={tab.url}
                                preserveScroll
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-16 flex-col items-center justify-center gap-1 text-[10px] font-medium transition-colors',
                                    active ? 'text-primary' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                <span className={cn('flex size-9 items-center justify-center rounded-full', active && 'bg-accent')}>
                                    <Icon className="size-[18px]" aria-hidden />
                                </span>
                                {tab.title}
                            </Link>
                        );
                    })}
                </div>
            </nav>

            <FlashToasts />
        </div>
    );
}
