import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { Component, type ErrorInfo, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';

declare global {
    const route: typeof routeFn;
}

const appName = 'Casa Luma';

class AppErrorBoundary extends Component<{ children: ReactNode }, { error: Error | null }> {
    constructor(props: { children: ReactNode }) {
        super(props);
        this.state = { error: null };
    }

    static getDerivedStateFromError(error: Error) {
        return { error };
    }

    componentDidCatch(error: Error, info: ErrorInfo) {
        console.error('Casa Luma UI Error:', error, info);
    }

    render() {
        if (this.state.error) {
            return (
                <div className="bg-background text-foreground flex min-h-screen items-center justify-center p-6">
                    <div className="bg-card max-w-lg space-y-4 rounded-xl border p-6 shadow-sm">
                        <h1 className="text-lg font-semibold">Terjadi kesalahan tampilan</h1>
                        <p className="text-muted-foreground text-sm">
                            Halaman gagal dimuat karena kesalahan skrip. Muat ulang halaman untuk mencoba lagi.
                        </p>
                        <pre className="bg-muted overflow-auto rounded-lg p-3 text-xs">{this.state.error.message}</pre>
                        <div className="flex gap-2">
                            <button
                                type="button"
                                onClick={() => window.location.reload()}
                                className="bg-primary text-primary-foreground rounded-lg px-4 py-2 text-sm font-medium"
                            >
                                Muat ulang halaman
                            </button>
                            <button
                                type="button"
                                onClick={() => {
                                    this.setState({ error: null });
                                    window.history.back();
                                }}
                                className="rounded-lg border px-4 py-2 text-sm font-medium"
                            >
                                Kembali
                            </button>
                        </div>
                    </div>
                </div>
            );
        }

        return this.props.children;
    }
}

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <AppErrorBoundary>
                <App {...props} />
            </AppErrorBoundary>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();

// Recover gracefully if a Vite chunk hash changed after a new build/deploy.
window.addEventListener('vite:preloadError', () => {
    window.location.reload();
});
