import { TextInput } from '@/components/hadir/filters';
import { Button } from '@/components/ui/button';
import { Camera, Check, QrCode, ScanLine } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

interface BarcodeDetectorLike {
    detect(source: CanvasImageSource): Promise<{ rawValue: string }[]>;
}
type BarcodeDetectorCtor = new (options?: { formats?: string[] }) => BarcodeDetectorLike;

function parseQrPayload(raw: string): string | null {
    const value = raw.trim();
    if (!value) return null;
    try {
        const parsed = JSON.parse(value) as { type?: string; token?: string };
        if (parsed && typeof parsed.token === 'string' && parsed.token.length > 0) {
            return parsed.token;
        }
    } catch {
        // Not JSON, treat the raw value as the token.
    }
    return value;
}

function getDetector(): BarcodeDetectorCtor | null {
    if (typeof window === 'undefined') return null;
    return (window as unknown as { BarcodeDetector?: BarcodeDetectorCtor }).BarcodeDetector ?? null;
}

/**
 * Rotating location QR scanner. Uses the native BarcodeDetector when the
 * browser supports it and always allows pasting the token manually, because
 * camera scanning is not available on every device.
 */
export function QrScanner({ onResult, disabled }: { onResult: (token: string) => void; disabled?: boolean }) {
    const videoRef = useRef<HTMLVideoElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const timerRef = useRef<number | null>(null);
    const [scanning, setScanning] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [manual, setManual] = useState('');
    const [success, setSuccess] = useState(false);

    const stop = useCallback(() => {
        if (timerRef.current) {
            window.clearInterval(timerRef.current);
            timerRef.current = null;
        }
        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;
        setScanning(false);
    }, []);

    useEffect(() => stop, [stop]);

    const handleRaw = useCallback(
        (raw: string) => {
            const token = parseQrPayload(raw);
            if (!token) return;
            setSuccess(true);
            onResult(token);
            stop();
        },
        [onResult, stop],
    );

    const start = async () => {
        setError(null);
        setSuccess(false);
        const Detector = getDetector();
        if (!Detector) {
            setError('Peramban ini belum mendukung pemindai QR kamera. Tempel token QR secara manual.');
            return;
        }
        if (!navigator.mediaDevices?.getUserMedia) {
            setError('Kamera tidak tersedia. Tempel token QR secara manual.');
            return;
        }
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment', width: { ideal: 1280 } },
                audio: false,
            });
            streamRef.current = stream;
            if (videoRef.current) {
                videoRef.current.srcObject = stream;
                await videoRef.current.play().catch(() => undefined);
            }
            const detector = new Detector({ formats: ['qr_code'] });
            setScanning(true);
            timerRef.current = window.setInterval(async () => {
                const video = videoRef.current;
                if (!video || video.readyState < 2) return;
                try {
                    const codes = await detector.detect(video);
                    if (codes.length > 0) handleRaw(codes[0].rawValue);
                } catch {
                    // A transient decode failure should not stop the scan loop.
                }
            }, 350);
        } catch {
            setError('Akses kamera ditolak. Tempel token QR secara manual.');
            stop();
        }
    };

    return (
        <div className="space-y-3">
            <div className="bg-muted relative aspect-square w-full overflow-hidden rounded-2xl border">
                <video ref={videoRef} playsInline muted className="size-full object-cover" aria-label="Pemindai QR lokasi" />
                {!scanning && (
                    <div className="bg-muted text-muted-foreground absolute inset-0 flex flex-col items-center justify-center gap-2 text-center">
                        <QrCode className="size-9" aria-hidden />
                        <p className="px-6 text-[12px]">Arahkan kamera ke layar QR di lokasi kerja.</p>
                    </div>
                )}
                {scanning && (
                    <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                        <ScanLine className="size-32 text-white/70" aria-hidden />
                    </div>
                )}
            </div>

            {error && <p className="text-warning text-[12px] leading-relaxed">{error}</p>}
            {success && (
                <p className="text-success inline-flex items-center gap-1.5 text-[12px] font-medium">
                    <Check className="size-4" /> Token QR terbaca
                </p>
            )}

            <div className="flex flex-wrap items-center gap-2">
                <Button type="button" variant="outline" onClick={() => void start()} disabled={scanning || disabled}>
                    <Camera /> {scanning ? 'Memindai...' : 'Buka kamera QR'}
                </Button>
                {scanning && (
                    <Button type="button" variant="ghost" onClick={stop}>
                        Hentikan
                    </Button>
                )}
            </div>

            <div className="space-y-1.5 border-t pt-3">
                <label htmlFor="qr-manual" className="text-muted-foreground text-[11px] font-medium">
                    Atau tempel token QR
                </label>
                <div className="flex gap-2">
                    <TextInput
                        id="qr-manual"
                        value={manual}
                        onChange={(event) => setManual(event.target.value)}
                        placeholder="Token dari layar lokasi"
                        disabled={disabled}
                    />
                    <Button type="button" onClick={() => handleRaw(manual)} disabled={!manual.trim() || disabled}>
                        Pakai
                    </Button>
                </div>
            </div>
        </div>
    );
}
