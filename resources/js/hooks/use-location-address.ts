import { useEffect, useRef, useState } from 'react';

export interface LocationAddressResult {
    address: string;
    source: string;
}

export interface UseLocationAddressOptions {
    onAddressFound?: (address: string) => void;
    onPositionFound?: (latitude: number, longitude: number) => void;
}

export function useLocationAddress(options: UseLocationAddressOptions = {}) {
    const [isPositionBusy, setPositionBusy] = useState(false);
    const [isAddressBusy, setAddressBusy] = useState(false);
    const [message, setMessage] = useState('');
    const [accuracy, setAccuracy] = useState<number | null>(null);
    const requestVersion = useRef(0);
    const addressRequest = useRef<AbortController | null>(null);

    const cancel = () => {
        requestVersion.current++;
        addressRequest.current?.abort();
        setPositionBusy(false);
        setAddressBusy(false);
    };

    const lookupAddress = async (latitude: number | string, longitude: number | string) => {
        const version = ++requestVersion.current;
        addressRequest.current?.abort();

        const controller = new AbortController();
        addressRequest.current = controller;
        setAddressBusy(true);
        setMessage('Mencari alamat dari OpenStreetMap...');

        try {
            const query = new URLSearchParams({
                latitude: String(latitude),
                longitude: String(longitude),
            });

            const response = await fetch(`/locations/reverse-geocode?${query}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });

            const result = await response.json();

            if (!response.ok || typeof result.address !== 'string') {
                throw new Error(result.message || 'Alamat tidak dapat ditemukan.');
            }

            if (version !== requestVersion.current) return;

            options.onAddressFound?.(result.address);
            setMessage('Alamat diisi dari OpenStreetMap / Nominatim. Periksa kembali sebelum menyimpan.');
        } catch (error) {
            if (version !== requestVersion.current) return;
            if (error instanceof Error && error.name === 'AbortError') return;

            setMessage(
                `${error instanceof Error ? error.message : 'Pencarian alamat gagal.'} Koordinat dan alamat sebelumnya tetap dipertahankan.`,
            );
        } finally {
            if (version === requestVersion.current) setAddressBusy(false);
        }
    };

    const useCurrentPosition = () => {
        cancel();

        if (!window.isSecureContext || !navigator.geolocation) {
            setMessage('GPS memerlukan HTTPS atau localhost dan browser yang mendukung lokasi.');
            return;
        }

        const version = ++requestVersion.current;
        setPositionBusy(true);
        setAccuracy(null);
        setMessage('Meminta posisi perangkat...');

        navigator.geolocation.getCurrentPosition(
            (position) => {
                if (version !== requestVersion.current) return;

                const { latitude, longitude, accuracy } = position.coords;
                setAccuracy(accuracy);
                setPositionBusy(false);

                options.onPositionFound?.(latitude, longitude);
                void lookupAddress(latitude, longitude);
            },
            (error) => {
                if (version !== requestVersion.current) return;
                setPositionBusy(false);

                let errorMsg = 'Posisi perangkat tidak tersedia. Periksa GPS atau isi koordinat manual.';
                if (error.code === 1) {
                    errorMsg = 'Izin lokasi ditolak. Izinkan lokasi di browser atau isi koordinat manual.';
                } else if (error.code === 3) {
                    errorMsg = 'Waktu pencarian GPS habis. Coba lagi di area terbuka atau isi manual.';
                }

                setMessage(errorMsg);
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
        );
    };

    // Cleanup on unmount
    useEffect(() => {
        return () => {
            // Invalidate any in-flight geolocation/reverse-geocode response
            // after the component unmounts.
            // eslint-disable-next-line react-hooks/exhaustive-deps
            requestVersion.current++;
            addressRequest.current?.abort();
        };
    }, []);

    return {
        isBusy: isPositionBusy || isAddressBusy,
        isPositionBusy,
        isAddressBusy,
        message,
        accuracy,
        useCurrentPosition,
        lookupAddress,
        cancel,
        setMessage,
    };
}
