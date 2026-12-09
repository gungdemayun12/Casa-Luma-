import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect, useRef, useState } from 'react';

export function parseCoordinates(latitude: string, longitude: string): [number, number] | null {
    if (!latitude.trim() || !longitude.trim()) return null;
    const lat = Number(latitude),
        lon = Number(longitude);
    return Number.isFinite(lat) && Number.isFinite(lon) && Math.abs(lat) <= 90 && Math.abs(lon) <= 180 ? [lat, lon] : null;
}

export function LocationMap({
    latitude,
    longitude,
    radius,
    onChange,
}: {
    latitude: string;
    longitude: string;
    radius: string;
    onChange: (lat: string, lon: string) => void;
}) {
    const container = useRef<HTMLDivElement>(null);
    const map = useRef<L.Map | null>(null);
    const marker = useRef<L.Marker | null>(null);
    const circle = useRef<L.Circle | null>(null);
    const change = useRef(onChange);
    const [tileError, setTileError] = useState(false);
    useEffect(() => {
        change.current = onChange;
    }, [onChange]);
    useEffect(() => {
        if (!container.current) return;
        const instance = L.map(container.current, { scrollWheelZoom: false }).setView([-2.5, 118], 4);
        map.current = instance;
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors',
        })
            .on('tileerror', () => setTileError(true))
            .addTo(instance);
        instance.on('click', (event: L.LeafletMouseEvent) => {
            const point = event.latlng.wrap();
            change.current(point.lat.toFixed(6), point.lng.toFixed(6));
        });
        const observer = new ResizeObserver(() => instance.invalidateSize());
        observer.observe(container.current);
        return () => {
            observer.disconnect();
            instance.remove();
            map.current = null;
            marker.current = null;
            circle.current = null;
        };
    }, []);
    useEffect(() => {
        const instance = map.current;
        if (!instance) return;
        const point = parseCoordinates(latitude, longitude);
        if (!point) {
            marker.current?.remove();
            circle.current?.remove();
            marker.current = null;
            circle.current = null;
            return;
        }
        const isFirstPoint = !marker.current;
        if (!marker.current) {
            marker.current = L.marker(point, {
                draggable: true,
                title: 'Titik lokasi kerja, geser untuk mengubah',
                icon: L.divIcon({
                    className: '',
                    html: '<span style="display:block;width:24px;height:24px;border:3px solid white;border-radius:50%;background:#166534;box-shadow:0 1px 5px #0008"></span>',
                    iconSize: [24, 24],
                    iconAnchor: [12, 12],
                }),
            })
                .addTo(instance)
                .on('dragend', () => {
                    const p = marker.current!.getLatLng().wrap();
                    change.current(p.lat.toFixed(6), p.lng.toFixed(6));
                });
        } else marker.current.setLatLng(point);
        const meters = Number(radius);
        if (Number.isFinite(meters) && meters > 0 && meters <= 1000) {
            if (!circle.current) circle.current = L.circle(point, { radius: meters, color: '#166534', weight: 2, fillOpacity: 0.12 }).addTo(instance);
            else circle.current.setLatLng(point).setRadius(meters);
        } else {
            circle.current?.remove();
            circle.current = null;
        }
        if (isFirstPoint || !instance.getBounds().contains(point)) {
            instance.setView(point, 17, { animate: false });
        }
    }, [latitude, longitude, radius]);
    return (
        <div className="overflow-hidden rounded-lg border">
            <div ref={container} className="relative z-0 h-64 w-full" role="region" aria-label="Peta lokasi kerja OpenStreetMap" />
            <p className="bg-muted/40 text-muted-foreground px-3 py-2 text-xs">
                {tileError
                    ? 'Peta gagal dimuat. Koordinat tetap dapat diisi manual.'
                    : 'Klik peta atau geser penanda. Lingkaran menunjukkan radius geofence. Koordinat juga dapat diisi manual.'}
            </p>
        </div>
    );
}
