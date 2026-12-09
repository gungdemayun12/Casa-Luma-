import { AuthUser, SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

export function useAuth(): { user: AuthUser; can: (permission: string | string[]) => boolean; hasRole: (role: string | string[]) => boolean } {
    const { auth, can } = usePage<SharedData>().props;

    return {
        user: auth.user,
        can: (permission) => {
            const list = Array.isArray(permission) ? permission : [permission];
            return list.some((item) => Boolean(can?.[item]));
        },
        hasRole: (role) => {
            const list = Array.isArray(role) ? role : [role];
            return list.some((item) => auth.user.roles.includes(item));
        },
    };
}
