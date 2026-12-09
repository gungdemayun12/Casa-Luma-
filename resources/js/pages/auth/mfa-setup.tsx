import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { Head, Link, useForm } from '@inertiajs/react';

export default function MfaSetup({ secret }: { secret: string; otpauth: string }) {
    const form = useForm({ code: '' });
    return (
        <AuthLayout title="Aktifkan autentikasi dua langkah" description="Tambahkan akun Casa Luma ke aplikasi autentikator sebelum melanjutkan.">
            <Head title="Aktifkan autentikasi dua langkah" />
            <ol className="mb-6 list-inside list-decimal space-y-3 text-sm">
                <li>Buka aplikasi autentikator dan pilih masukkan kunci secara manual.</li>
                <li>Pilih jenis kode berbasis waktu, lalu masukkan kunci berikut.</li>
            </ol>
            <div className="mb-6 space-y-2">
                <Label htmlFor="secret">Kunci autentikator</Label>
                <Input id="secret" className="min-h-11 font-mono" readOnly value={secret} onFocus={(event) => event.target.select()} />
                <p className="text-muted-foreground text-sm">Simpan kunci ini secara pribadi. Jangan kirim kepada orang lain.</p>
            </div>
            <form
                className="space-y-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post('/mfa/setup', { onFinish: () => form.reset('code') });
                }}
            >
                <div className="space-y-2">
                    <Label htmlFor="code">Kode 6 digit</Label>
                    <Input
                        id="code"
                        className="min-h-11 tabular-nums"
                        autoComplete="one-time-code"
                        inputMode="numeric"
                        pattern="[0-9]{6}"
                        maxLength={6}
                        required
                        value={form.data.code}
                        onChange={(event) => form.setData('code', event.target.value)}
                    />
                    <InputError message={form.errors.code} />
                </div>
                <Button className="min-h-11 w-full" disabled={form.processing}>
                    {form.processing ? 'Memverifikasi...' : 'Aktifkan dan lanjutkan'}
                </Button>
            </form>
            <Link className="mt-4 flex min-h-11 items-center justify-center text-sm underline" href="/logout" method="post" as="button">
                Keluar
            </Link>
        </AuthLayout>
    );
}
