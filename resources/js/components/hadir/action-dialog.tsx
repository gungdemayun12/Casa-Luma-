import { Textarea } from '@/components/hadir/filters';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import { LoaderCircle } from 'lucide-react';
import { ReactNode, useEffect, useState } from 'react';

export function ActionDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel = 'Simpan',
    cancelLabel = 'Batal',
    tone = 'primary',
    processing = false,
    requireReason = false,
    reasonLabel = 'Catatan',
    reasonPlaceholder = 'Tuliskan alasan atau catatan…',
    reason,
    onReasonChange,
    onSubmit,
    children,
    confirmDisabled = false,
    minLength = 0,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    tone?: 'primary' | 'danger';
    processing?: boolean;
    requireReason?: boolean;
    reasonLabel?: string;
    reasonPlaceholder?: string;
    reason?: string;
    onReasonChange?: (value: string) => void;
    onSubmit: (reason: string) => void;
    children?: ReactNode;
    confirmDisabled?: boolean;
    minLength?: number;
}) {
    const [internalReason, setInternalReason] = useState('');
    const controlled = reason !== undefined;
    const value = controlled ? reason : internalReason;
    const setValue = (next: string) => {
        if (controlled) onReasonChange?.(next);
        else setInternalReason(next);
    };

    useEffect(() => {
        if (!open) {
            if (!controlled) setInternalReason('');
        }
    }, [open, controlled]);

    const invalid = requireReason && value.trim().length < Math.max(1, minLength);

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-w-md">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    {description && <DialogDescription>{description}</DialogDescription>}
                </DialogHeader>
                <form
                    className="space-y-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!invalid) onSubmit(value.trim());
                    }}
                >
                    {children}
                    {(requireReason || reasonLabel) && (
                        <div className="grid gap-1.5">
                            <label htmlFor="action-reason" className="text-[13px] font-medium">
                                {reasonLabel}
                                {requireReason && <span className="text-danger ml-0.5">*</span>}
                            </label>
                            <Textarea
                                id="action-reason"
                                value={value}
                                onChange={(event) => setValue(event.target.value)}
                                placeholder={reasonPlaceholder}
                                autoFocus
                                required={requireReason}
                                minLength={minLength || undefined}
                            />
                            {requireReason && minLength > 0 && (
                                <p className={cn('text-[11px]', value.trim().length >= minLength ? 'text-muted-foreground' : 'text-warning')}>
                                    {value.trim().length}/{minLength} karakter minimum
                                </p>
                            )}
                        </div>
                    )}
                    <DialogFooter className="gap-2 pt-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => onOpenChange(false)} disabled={processing}>
                            {cancelLabel}
                        </Button>
                        <Button
                            type="submit"
                            size="sm"
                            variant={tone === 'danger' ? 'destructive' : 'default'}
                            disabled={processing || invalid || confirmDisabled}
                        >
                            {processing && <LoaderCircle className="size-3.5 animate-spin" />}
                            {confirmLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
