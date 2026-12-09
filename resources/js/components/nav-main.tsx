import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavGroup, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { canOpenNavItem } from './hadir/access';
import { isNavItemActive, navItemTitle } from './hadir/navigation';

export function NavMain({ groups = [] }: { groups?: NavGroup[] }) {
    const page = usePage<SharedData & { url: string }>();
    const hasEmployeeProfile = Boolean(page.props.auth?.user?.employee);
    // Company-wide readers keep the broad labels; team-scoped roles get honest ones.
    const isCompanyWide = Boolean(page.props.can?.['employee.view.any']);
    const can = (permission?: string | string[]) => {
        if (!permission) return true;
        const list = Array.isArray(permission) ? permission : [permission];
        return list.some((item) => Boolean(page.props.can?.[item]));
    };
    // A menu is shown only when its destination really opens for this account.
    const canOpen = (item: NavGroup['items'][number]) => canOpenNavItem(item, can, hasEmployeeProfile);

    return (
        <>
            {groups
                .filter((group) => group.items.some(canOpen))
                .map((group) => (
                    <SidebarGroup key={group.title} className="px-2 py-1">
                        <SidebarGroupLabel className="mono text-muted-foreground text-[9px] font-semibold tracking-[0.2em] uppercase">
                            {group.title}
                        </SidebarGroupLabel>
                        <SidebarMenu className="gap-0.5">
                            {group.items
                                .filter(canOpen)
                                .map((item) => {
                                    const active = isNavItemActive(item.url, page.url, item.exact);
                                    const Icon = item.icon;
                                    const label = navItemTitle(item, isCompanyWide);
                                    return (
                                        <SidebarMenuItem key={item.title}>
                                            <SidebarMenuButton
                                                asChild
                                                isActive={active}
                                                tooltip={label}
                                                className="data-[active=true]:bg-accent data-[active=true]:text-primary h-9 rounded-lg text-[13px] font-medium transition-colors data-[active=true]:font-semibold data-[active=true]:shadow-[inset_2px_0_0_var(--primary)]"
                                            >
                                                <Link href={item.url} prefetch={false}>
                                                    {Icon && <Icon className="size-4" aria-hidden />}
                                                    <span>{label}</span>
                                                    {item.badge ? (
                                                        <span className="mono bg-primary text-primary-foreground ml-auto rounded-full px-1.5 py-0.5 text-[9px]">
                                                            {item.badge}
                                                        </span>
                                                    ) : null}
                                                </Link>
                                            </SidebarMenuButton>
                                        </SidebarMenuItem>
                                    );
                                })}
                        </SidebarMenu>
                    </SidebarGroup>
                ))}
        </>
    );
}
