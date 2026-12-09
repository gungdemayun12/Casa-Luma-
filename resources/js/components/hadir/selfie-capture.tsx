import { Button } from '@/components/ui/button';
import { Camera, CameraOff, Check, RefreshCcw } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * Front-camera selfie capture. Falls back to the native file picker when
 * `getUserMedia` is unavailable or the camera permission is refused, so an
 * employee can still submit a punch on older browsers.
 */
export function SelfieCapture({ onCapture, disabled }: { onCapture: (blob: Blob | null) => void; disabled?: boolean }) {
    const videoRef = useRef<HTMLVideoElement | null>(null);
    const canvasRef = useRef<HTMLCanvasElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const previewUrlRef = useRef<string | null>(null);
    const [preview, setPreview] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [starting, setStarting] = useState(false);
    const [live, setLive] = useState(false);

    const stop = useCallback(() => {
        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;
        setLive(false);
    }, []);

    const releasePreview = useCallback(() => {
        if (previewUrlRef.current) {
            URL.revokeObjectURL(previewUrlRef.current);
            previewUrlRef.current = null;
        }
    }, []);

    const showPreview = useCallback(
        (blob: Blob) => {
            releasePreview();
            const url = URL.createObjectURL(blob);
            previewUrlRef.current = url;
            setPreview(url);
        },
        [releasePreview],
    );

    const start = useCallback(async () => {
        if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
            setError('Kamera tidak tersedia di peramban ini. Gunakan unggah foto.');
            return;
        }
        setError(null);
        setStarting(true);
        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'user', width: { ideal: 720 }, height: { ideal: 720 } },
                audio: false,
            });
            streamRef.current = stream;
            if (videoRef.current) {
                videoRef.current.srcObject = stream;
                await videoRef.current.play().catch(() => undefined);
            }
            setLive(true);
        } catch {
            setError('Akses kamera ditolak atau tidak tersedia. Gunakan unggah foto sebagai gantinya.');
        } finally {
            setStarting(false);
        }
    }, []);

    useEffect(() => {
        void start();
        return () => {
            stop();
            releasePreview();
        };
    }, [releasePreview, start, stop]);

    const shoot = () => {
        const video = videoRef.current;
        const canvas = canvasRef.current;
        if (!video || !canvas || !video.videoWidth) {
            setError('Kamera belum siap. Tunggu sebentar lalu coba lagi.');
            return;
        }
        const targetAspect = 4 / 5;
        let sourceWidth = video.videoWidth;
        let sourceHeight = video.videoHeight;
        if (sourceWidth / sourceHeight > targetAspect) {
            sourceWidth = sourceHeight * targetAspect;
        } else {
            sourceHeight = sourceWidth / targetAspect;
        }
        const sourceX = (video.videoWidth - sourceWidth) / 2;
        const sourceY = (video.videoHeight - sourceHeight) / 2;
        canvas.width = Math.round(sourceWidth);
        canvas.height = Math.round(sourceHeight);
        const context = canvas.getContext('2d');
        if (!context) {
            setError('Foto tidak dapat diproses. Coba ambil ulang.');
            return;
        }
        context.drawImage(video, sourceX, sourceY, sourceWidth, sourceHeight, 0, 0, canvas.width, canvas.height);
        canvas.toBlob(
            (blob) => {
                if (!blob) {
                    setError('Foto tidak dapat diproses. Coba ambil ulang.');
                    return;
                }
                stop();
                showPreview(blob);
                onCapture(blob);
            },
            'image/jpeg',
            0.85,
        );
    };

    const retake = () => {
        releasePreview();
        setPreview(null);
        onCapture(null);
        void start();
    };

    return (
        <div className="space-y-3">
            <div className="relative aspect-[4/5] w-full overflow-hidden rounded-xl border bg-black">
                {preview ? (
                    <img src={preview} alt="Pratinjau selfie" className="size-full object-cover" />
                ) : (
                    <>
                        <video ref={videoRef} playsInline muted className="size-full object-cover" aria-label="Pratinjau kamera depan" />
                        {!live && (
                            <div className="bg-muted text-muted-foreground absolute inset-0 flex flex-col items-center justify-center gap-2 text-center">
                                <CameraOff className="size-8" aria-hidden />
                                <p className="px-6 text-[12px]">{starting ? 'Menyalakan kamera...' : 'Kamera belum aktif'}</p>
                            </div>
                        )}
                        <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <div className="h-[64%] w-[48%] rounded-[50%] border-2 border-dashed border-white/60" aria-hidden />
                        </div>
                    </>
                )}
                <canvas ref={canvasRef} className="hidden" />
            </div>

            {error && <p className="text-danger text-[12px] leading-relaxed">{error}</p>}

            <div className="flex flex-wrap items-center gap-2">
                {preview ? (
                    <Button type="button" variant="outline" className="min-h-11" onClick={retake} disabled={disabled}>
                        <RefreshCcw /> Ambil ulang
                    </Button>
                ) : (
                    <Button type="button" className="min-h-11" onClick={shoot} disabled={!live || disabled}>
                        <Camera /> Ambil selfie
                    </Button>
                )}
                <label className="text-muted-foreground focus-within:ring-ring inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-md border px-3 text-[12px] focus-within:ring-2">
                    <input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        capture="user"
                        className="sr-only"
                        disabled={disabled}
                        onChange={(event) => {
                            const file = event.target.files?.[0];
                            if (!file) return;
                            event.target.value = '';
                            stop();
                            setError(null);
                            showPreview(file);
                            onCapture(file);
                        }}
                    />
                    Unggah foto
                </label>
                {preview && (
                    <span role="status" className="text-success inline-flex min-h-11 items-center gap-1 text-[11px] font-medium">
                        <Check className="size-3.5" /> Foto siap, belum dikirim
                    </span>
                )}
            </div>
        </div>
    );
}
