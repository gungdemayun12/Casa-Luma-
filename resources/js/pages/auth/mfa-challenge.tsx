import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

export default function MfaChallenge() {
    const [recovery, setRecovery] = useState(false);
    const form = useForm({ code: '' });
    return (
        <AuthLayout
            title="Verifikasi dua langkah"
            description={
                recovery ? 'Masukkan satu kode pemulihan yang belum pernah digunakan.' : 'Masukkan kode terbaru dari aplikasi autentikator Anda.'
            }
        >
            <Head title="Verifikasi dua langkah" />
            <form
                className="space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/mfa/challenge', { onFinish: () => form.reset('code') });
                }}
            >
                <div className="space-y-2">
                    <Label htmlFor="code">{recovery ? 'Kode pemulihan' : 'Kode autentikator'}</Label>
                    <Input
                        id="code"
                        className="min-h-11"
                        autoFocus
                        autoComplete="one-time-code"
                        inputMode={recovery ? 'text' : 'numeric'}
                        required
                        value={form.data.code}
                        onChange={(event) => form.setData('code', event.target.value)}
                    />
                    <InputError message={form.errors.code} />
                </div>
                <Button className="min-h-11 w-full" disabled={form.processing}>
                    {form.processing ? 'Memverifikasi...' : 'Verifikasi dan masuk'}
                </Button>
            </form>
            <Button
                className="mt-3 min-h-11 w-full"
                variant="ghost"
                disabled={form.processing}
                onClick={() => {
                    setRecovery(!recovery);
                    form.reset();
                    form.clearErrors();
                }}
            >
                {recovery ? 'Gunakan aplikasi autentikator' : 'Gunakan kode pemulihan'}
            </Button>
            <Link className="mt-2 flex min-h-11 items-center justify-center text-sm underline" href="/logout" method="post" as="button">
                Keluar
            </Link>
        </AuthLayout>
    );
}
