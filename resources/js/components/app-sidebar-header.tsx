import AppLogoIcon from '@/components/app-logo-icon';
import AppearanceToggleDropdown from '@/components/appearance-dropdown';
import { Breadcrumbs } from '@/components/breadcrumbs';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useClock } from '@/hooks/use-clock';
import { relativeTime } from '@/lib/hadir';
import { type BreadcrumbItem as BreadcrumbItemType, SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { notifications, unreadNotifications } = usePage<SharedData>().props;
    const { time, date } = useClock(1000);

    return (
        <header className="border-border/60 bg-background/85 sticky top-0 z-30 flex h-16 shrink-0 items-center gap-2 border-b px-4 backdrop-blur-md transition-[width,height] ease-linear sm:px-6">
            <div className="flex min-w-0 flex-1 items-center gap-2">
                <SidebarTrigger className="-ml-1 shrink-0" />
                <Link
                    href="/dashboard"
                    aria-label="Casa Luma"
                    className="flex size-11 shrink-0 items-center justify-center rounded-sm text-[#173E35] focus-visible:outline-2 focus-visible:outline-offset-2 md:hidden dark:text-[#FAF7F0]"
                >
                    <AppLogoIcon className="size-7" />
                </Link>
                <span className="bg-border hidden h-4 w-px sm:block" aria-hidden />
                <div className="min-w-0">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </div>

            <div className="flex items-center gap-1.5">
                <div className="mr-2 hidden text-right lg:block">
                    <p className="mono tabular text-[12px] leading-none font-semibold">{time}</p>
                    <p className="text-muted-foreground mt-1 text-[9px] tracking-[0.12em] uppercase">{date}</p>
                </div>

                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <button
                            type="button"
                            className="text-muted-foreground hover:bg-accent hover:text-accent-foreground relative flex size-9 items-center justify-center rounded-lg transition-colors"
                            aria-label={`Notifikasi${unreadNotifications ? `, ${unreadNotifications} belum dibaca` : ''}`}
                        >
                            <Bell className="size-[18px]" aria-hidden />
                            {unreadNotifications > 0 && (
                                <span className="mono bg-danger text-danger-foreground absolute top-1.5 right-1.5 flex min-w-4 items-center justify-center rounded-full px-1 text-[8px] leading-4 font-bold">
                                    {unreadNotifications > 9 ? '9+' : unreadNotifications}
                                </span>
                            )}
                        </button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" className="w-[340px] rounded-xl">
                        <div className="flex items-center justify-between px-3 py-2">
                            <DropdownMenuLabel className="p-0 text-[13px]">Notifikasi</DropdownMenuLabel>
                            {unreadNotifications > 0 && (
                                <button
                                    type="button"
                                    onClick={() => router.post(route('notifications.read-all'), {}, { preserveScroll: true })}
                                    className="text-primary flex items-center gap-1 text-[10px] font-medium hover:underline"
                                >
                                    <CheckCheck className="size-3" /> Tandai semua
                                </button>
                            )}
                        </div>
                        <DropdownMenuSeparator />
                        {notifications.length === 0 ? (
                            <p className="text-muted-foreground px-3 py-8 text-center text-[12px]">Belum ada notifikasi baru.</p>
                        ) : (
                            notifications.map((notification) => (
                                <DropdownMenuItem
                                    key={notification.id}
                                    className="cursor-pointer flex-col items-start gap-0.5 px-3 py-2.5"
                                    onSelect={() => router.post(route('notifications.read', notification.id))}
                                >
                                    <p className="text-[12px] font-semibold">{notification.title}</p>
                                    <p className="text-muted-foreground line-clamp-2 text-[11px] leading-relaxed">{notification.message}</p>
                                    <p className="text-muted-foreground mt-0.5 text-[9px]">{relativeTime(notification.created_at)}</p>
                                </DropdownMenuItem>
                            ))
                        )}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild>
                            <Link href="/notifications" className="w-full justify-center text-[11px] font-medium">
                                Lihat semua notifikasi
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>

                <AppearanceToggleDropdown />
            </div>
        </header>
    );
}
