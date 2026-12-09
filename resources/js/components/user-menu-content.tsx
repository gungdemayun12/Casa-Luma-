import { DropdownMenuGroup, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { roleLabel } from '@/lib/hadir';
import { type User } from '@/types';
import { Link } from '@inertiajs/react';
import { KeyRound, LogOut, Smartphone, UserCog } from 'lucide-react';

interface UserMenuContentProps {
    user: User;
}

export function UserMenuContent({ user }: UserMenuContentProps) {
    const cleanup = useMobileNavigation();

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
            </DropdownMenuLabel>
            <div className="px-1 pb-1">
                <p className="mono text-muted-foreground text-[9px] tracking-[0.16em] uppercase">{roleLabel(user.role)}</p>
            </div>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link className="block w-full" href={route('profile.edit')} as="button" prefetch onClick={cleanup}>
                        <UserCog className="mr-2 size-4" />
                        Profil & keamanan
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link className="block w-full" href={route('password.edit')} as="button" prefetch onClick={cleanup}>
                        <KeyRound className="mr-2 size-4" />
                        Ubah kata sandi
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <a className="flex w-full items-center" href="/m" target="_blank" rel="noopener noreferrer" onClick={cleanup}>
                        <Smartphone className="mr-2 size-4" />
                        Mode absen ponsel
                    </a>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link className="text-danger focus:text-danger block w-full" method="post" href={route('logout')} as="button" onClick={cleanup}>
                    <LogOut className="mr-2 size-4" />
                    Keluar
                </Link>
            </DropdownMenuItem>
        </>
    );
}
