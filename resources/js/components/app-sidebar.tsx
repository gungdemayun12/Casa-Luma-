import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarRail,
} from '@/components/ui/sidebar';
import { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Smartphone } from 'lucide-react';
import { useLayoutEffect, useRef } from 'react';
import AppLogo from './app-logo';
import { canUseMobileMode } from './hadir/access';
import { navigationGroups } from './hadir/navigation';

const SIDEBAR_SCROLL_KEY = 'hadir_sidebar_scroll_top';
let memorySidebarScrollTop = 0;

export function AppSidebar() {
    const { company, can, auth } = usePage<SharedData>().props;
    const canMobile = canUseMobileMode(can ?? {}, Boolean(auth?.user?.employee));
    const contentRef = useRef<HTMLDivElement | null>(null);

    useLayoutEffect(() => {
        const el = contentRef.current;
        if (!el) return;
        const stored = typeof window !== 'undefined' ? Number(window.sessionStorage.getItem(SIDEBAR_SCROLL_KEY) ?? 0) : 0;
        const target = memorySidebarScrollTop || stored;
        if (target > 0) {
            el.scrollTop = target;
        }
    }, []);

    const handleScroll = (event: React.UIEvent<HTMLDivElement>) => {
        const top = event.currentTarget.scrollTop;
        memorySidebarScrollTop = top;
        if (typeof window !== 'undefined') {
            window.sessionStorage.setItem(SIDEBAR_SCROLL_KEY, String(top));
        }
    };

    return (
        <Sidebar collapsible="icon" variant="inset" className="border-sidebar-border/70">
            <SidebarHeader className="px-2 pt-2">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild className="hover:bg-transparent">
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                {company && (
                    <div className="border-sidebar-border/70 bg-sidebar-accent/40 mx-2 mt-1 flex items-center gap-2 rounded-lg border px-2.5 py-1.5 group-data-[collapsible=icon]:hidden">
                        <span className="bg-success size-1.5 rounded-full" aria-hidden />
                        <p className="text-sidebar-foreground/80 truncate text-[10px] font-medium">{company.name}</p>
                    </div>
                )}
            </SidebarHeader>

            <SidebarContent ref={contentRef} onScroll={handleScroll} className="px-0 py-1">
                <NavMain groups={navigationGroups} />
            </SidebarContent>

            <SidebarFooter className="px-2 pb-2">
                {canMobile && (
                    <SidebarGroup className="p-0">
                        <SidebarMenu>
                            <SidebarMenuItem>
                                <SidebarMenuButton
                                    asChild
                                    tooltip="Buka mode ponsel (tab baru)"
                                    className="border-sidebar-border text-sidebar-foreground/75 h-9 rounded-lg border border-dashed text-[12px]"
                                >
                                    <a href="/m" target="_blank" rel="noopener noreferrer">
                                        <Smartphone className="size-4" aria-hidden />
                                        <span>Mode absen ponsel</span>
                                    </a>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        </SidebarMenu>
                    </SidebarGroup>
                )}
                <NavUser />
            </SidebarFooter>
            <SidebarRail />
        </Sidebar>
    );
}
