export const LOCATION_MAX_AGE_MS = 30_000;

export interface AttendanceLocation {
    latitude: number;
    longitude: number;
    accuracy: number;
    timestamp: number;
}

export function isRecentLocation(fix: AttendanceLocation | null, now = Date.now()): fix is AttendanceLocation {
    return fix !== null && Number.isFinite(fix.timestamp) && now >= fix.timestamp && now - fix.timestamp < LOCATION_MAX_AGE_MS;
}

export function readLocation(position: GeolocationPosition, now = Date.now()): AttendanceLocation | null {
    const { latitude, longitude, accuracy } = position.coords;
    const fix = { latitude, longitude, accuracy, timestamp: position.timestamp };
    if (
        !Number.isFinite(latitude) ||
        Math.abs(latitude) > 90 ||
        !Number.isFinite(longitude) ||
        Math.abs(longitude) > 180 ||
        !Number.isFinite(accuracy) ||
        accuracy < 0 ||
        !isRecentLocation(fix, now)
    )
        return null;
    return fix;
}

export function trackAttendanceLocation(
    geolocation: Geolocation,
    onFix: (fix: AttendanceLocation) => void,
    onEnd: (error?: GeolocationPositionError) => void,
    accuracyThreshold: number,
): () => void {
    let active = true;
    let timeoutId: ReturnType<typeof setTimeout> | undefined;
    let lastError: GeolocationPositionError | undefined;
    let latestTimestamp = 0;
    const stop = () => {
        active = false;
        geolocation.clearWatch(watchId);
        if (timeoutId !== undefined) clearTimeout(timeoutId);
    };
    const finish = (error?: GeolocationPositionError) => {
        if (!active) return;
        stop();
        onEnd(error);
    };
    const watchId = geolocation.watchPosition(
        (position) => {
            if (!active) return;
            const fix = readLocation(position);
            if (!fix || fix.timestamp < latestTimestamp) return;
            latestTimestamp = fix.timestamp;
            onFix(fix);
            if (fix.accuracy <= accuracyThreshold) finish();
        },
        (error) => {
            if (!active) return;
            lastError = error;
            if (error.code === 1) finish(error);
        },
        { enableHighAccuracy: true, maximumAge: 0, timeout: 15_000 },
    );
    if (active) timeoutId = setTimeout(() => finish(lastError), 15_000);
    else geolocation.clearWatch(watchId);
    return stop;
}
