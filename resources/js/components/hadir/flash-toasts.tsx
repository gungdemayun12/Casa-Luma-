import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { FlashData, SharedData } from '@/types';
import { toast as swalToast } from '@/utils/swal';
import { router, usePage } from '@inertiajs/react';
import { Copy, KeyRound } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

export function FlashToasts() {
    const page = usePage<SharedData>();
    const flash = page.props.flash as FlashData | undefined;
    const errors = page.props.errors as Record<string, string> | undefined;
    const [recoveryCodes, setRecoveryCodes] = useState<string[] | null>(null);
    const seen = useRef<string>('');

    useEffect(() => {
        return router.on('start', () => {
            seen.current = '';
        });
    }, []);

    useEffect(() => {
        const messages: { tone: 'success' | 'error'; message: string }[] = [];
        if (flash?.success) messages.push({ tone: 'success', message: flash.success });
        if (flash?.error) messages.push({ tone: 'error', message: flash.error });

        const firstError = errors ? Object.values(errors).find((value) => typeof value === 'string' && value.length > 0) : undefined;
        if (!flash?.error && firstError) {
            messages.push({ tone: 'error', message: firstError });
        }

        const signature = messages.map((item) => `${item.tone}:${item.message}`).join('|');
        if (signature && signature !== seen.current) {
            seen.current = signature;
            messages.forEach((item) => {
                void swalToast.fire({
                    icon: item.tone,
                    title: item.message,
                });
            });
        } else if (!signature) {
            seen.current = '';
        }
    }, [flash?.success, flash?.error, errors]);

    useEffect(() => {
        if (flash?.recovery_codes?.length) {
            setRecoveryCodes(flash.recovery_codes);
        }
    }, [flash?.recovery_codes]);

    return (
        <Dialog open={Boolean(recoveryCodes)} onOpenChange={(open) => !open && setRecoveryCodes(null)}>
            <DialogContent className="max-w-md">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <KeyRound className="text-primary size-4" aria-hidden />
                        Simpan kode pemulihan
                    </DialogTitle>
                    <DialogDescription>
                        MFA aktif. Simpan kode ini di tempat aman. Setiap kode hanya dapat dipakai sekali jika perangkat autentikator hilang.
                    </DialogDescription>
                </DialogHeader>
                <div className="bg-muted/50 grid grid-cols-2 gap-1.5 rounded-xl border p-3">
                    {recoveryCodes?.map((code) => (
                        <code key={code} className="mono bg-card rounded px-2 py-1.5 text-center text-[12px] tracking-wider">
                            {code}
                        </code>
                    ))}
                </div>
                <DialogFooter className="gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            void navigator.clipboard?.writeText((recoveryCodes ?? []).join('\n'));
                        }}
                    >
                        <Copy className="size-3.5" /> Salin semua
                    </Button>
                    <Button type="button" size="sm" onClick={() => setRecoveryCodes(null)}>
                        Sudah saya simpan
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
