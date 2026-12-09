import { cn } from '@/lib/utils';
import { Paginator } from '@/types';
import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

export function Pagination({ paginator, className, label = 'data' }: { paginator: Paginator<unknown>; className?: string; label?: string }) {
    if (paginator.last_page <= 1) {
        return (
            <div className={cn('text-muted-foreground flex items-center justify-between gap-3 border-t px-4 py-3 text-xs', className)}>
                <span>
                    {paginator.total.toLocaleString('id-ID')} {label}
                </span>
            </div>
        );
    }

    const pages: (number | 'ellipsis')[] = [];
    const windowSize = 2;
    const start = Math.max(2, paginator.current_page - windowSize);
    const end = Math.min(paginator.last_page - 1, paginator.current_page + windowSize);

    pages.push(1);
    if (start > 2) pages.push('ellipsis');
    for (let page = start; page <= end; page++) pages.push(page);
    if (end < paginator.last_page - 1) pages.push('ellipsis');
    if (paginator.last_page > 1) pages.push(paginator.last_page);

    const linkFor = (page: number) => {
        const params = new URLSearchParams(paginator.path.split('?')[1] ?? '');
        params.set('page', String(page));
        return `${paginator.path.split('?')[0]}?${params.toString()}`;
    };

    return (
        <div className={cn('flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3', className)}>
            <p className="text-muted-foreground text-xs">
                <span className="mono text-foreground">{paginator.from ?? 0}</span>–<span className="mono text-foreground">{paginator.to ?? 0}</span>{' '}
                dari <span className="mono text-foreground">{paginator.total.toLocaleString('id-ID')}</span> {label}
            </p>
            <nav className="flex items-center gap-1" aria-label="Navigasi halaman">
                <Link
                    href={paginator.prev_page_url ?? '#'}
                    preserveScroll
                    aria-disabled={!paginator.prev_page_url}
                    className={cn(
                        'text-muted-foreground flex size-8 items-center justify-center rounded-lg border transition-colors',
                        paginator.prev_page_url ? 'bg-card hover:bg-accent hover:text-accent-foreground' : 'pointer-events-none opacity-40',
                    )}
                    aria-label="Halaman sebelumnya"
                >
                    <ChevronLeft className="size-4" />
                </Link>
                {pages.map((page, index) =>
                    page === 'ellipsis' ? (
                        <span key={`e-${index}`} className="text-muted-foreground px-1 text-xs">
                            …
                        </span>
                    ) : (
                        <Link
                            key={page}
                            href={linkFor(page)}
                            preserveScroll
                            aria-current={page === paginator.current_page ? 'page' : undefined}
                            className={cn(
                                'mono flex size-8 items-center justify-center rounded-lg border text-xs transition-colors',
                                page === paginator.current_page
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'bg-card text-muted-foreground hover:bg-accent hover:text-accent-foreground',
                            )}
                        >
                            {page}
                        </Link>
                    ),
                )}
                <Link
                    href={paginator.next_page_url ?? '#'}
                    preserveScroll
                    aria-disabled={!paginator.next_page_url}
                    className={cn(
                        'text-muted-foreground flex size-8 items-center justify-center rounded-lg border transition-colors',
                        paginator.next_page_url ? 'bg-card hover:bg-accent hover:text-accent-foreground' : 'pointer-events-none opacity-40',
                    )}
                    aria-label="Halaman berikutnya"
                >
                    <ChevronRight className="size-4" />
                </Link>
            </nav>
        </div>
    );
}
