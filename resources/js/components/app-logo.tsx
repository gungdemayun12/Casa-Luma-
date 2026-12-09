import { cn } from '@/lib/utils';
import AppLogoIcon from './app-logo-icon';

export default function AppLogo({ stacked = false, compact = false, inverse = false }: { stacked?: boolean; compact?: boolean; inverse?: boolean }) {
    return (
        <span
            role="img"
            aria-label="Casa Luma"
            className={cn(
                'inline-flex shrink-0 items-center',
                inverse ? 'text-[#FAF7F0]' : 'text-[#173E35] dark:text-[#FAF7F0]',
                stacked ? 'w-52 flex-col gap-3' : 'gap-2 group-data-[collapsible=icon]:gap-0',
            )}
        >
            <AppLogoIcon className={cn('shrink-0', stacked ? 'size-16' : compact ? 'size-6' : 'size-8')} />
            <span
                aria-hidden="true"
                className={cn(
                    'font-serif leading-none font-normal tracking-[0.02em] whitespace-nowrap',
                    stacked ? 'text-[34px]' : compact ? 'text-[18px]' : 'text-[24px] group-data-[collapsible=icon]:hidden',
                )}
            >
                Casa Luma
            </span>
        </span>
    );
}
