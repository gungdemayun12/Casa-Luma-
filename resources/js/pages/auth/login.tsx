import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { Head, useForm } from '@inertiajs/react';

export default function Login({ status, canResetPassword }: { status?: string; canResetPassword: boolean }) {
    const form = useForm<{ email: string; password: string; remember: boolean }>({ email: '', password: '', remember: false });
    return (
        <AuthLayout title="Masuk ke Casa Luma" description="Gunakan akun perusahaan untuk mencatat dan mengelola kehadiran.">
            <Head title="Masuk" />
            {status && (
                <p role="status" className="mb-4 text-sm">
                    {status}
                </p>
            )}
            <form
                className="space-y-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(route('login'), { onFinish: () => form.reset('password') });
                }}
            >
                <div className="space-y-2">
                    <Label htmlFor="email">Email</Label>
                    <Input
                        className="min-h-11"
                        id="email"
                        type="email"
                        required
                        autoFocus
                        autoComplete="email"
                        value={form.data.email}
                        onChange={(event) => form.setData('email', event.target.value)}
                    />
                    <InputError message={form.errors.email} />
                </div>
                <div className="space-y-2">
                    <Label htmlFor="password">Kata sandi</Label>
                    <Input
                        className="min-h-11"
                        id="password"
                        type="password"
                        required
                        autoComplete="current-password"
                        value={form.data.password}
                        onChange={(event) => form.setData('password', event.target.value)}
                    />
                    <InputError message={form.errors.password} />
                </div>
                <div className="border-border/70 bg-muted/40 flex items-start gap-3 rounded-md border p-3">
                    <Checkbox
                        id="remember"
                        className="mt-0.5"
                        checked={form.data.remember}
                        onCheckedChange={(checked) => form.setData('remember', checked === true)}
                    />
                    <div className="space-y-1">
                        <Label htmlFor="remember" className="cursor-pointer">
                            Simpan sesi di perangkat ini
                        </Label>
                        <p className="text-muted-foreground text-xs leading-relaxed">
                            Anda tidak perlu masuk ulang saat membuka aplikasi di perangkat ini, termasuk untuk absen. Jangan aktifkan jika memakai
                            perangkat bersama.
                        </p>
                    </div>
                </div>
                <Button className="min-h-11 w-full" disabled={form.processing}>
                    {form.processing ? 'Sedang masuk...' : 'Masuk'}
                </Button>
                {canResetPassword && (
                    <TextLink href={route('password.request')} className="flex min-h-11 items-center justify-center text-sm">
                        Lupa kata sandi?
                    </TextLink>
                )}
                <p className="text-muted-foreground text-center text-sm">Belum memiliki akun? Hubungi HR untuk mendapatkan akses.</p>
            </form>
        </AuthLayout>
    );
}
