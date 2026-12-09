import { companyTimezone } from '@/lib/hadir';
import { useEffect, useState } from 'react';

export function useClock(intervalMs = 1000) {
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        const timer = window.setInterval(() => setNow(new Date()), intervalMs);
        return () => window.clearInterval(timer);
    }, [intervalMs]);

    const time = new Intl.DateTimeFormat('id-ID', {
        timeZone: companyTimezone(),
        hour: '2-digit',
        minute: '2-digit',
        second: intervalMs < 60_000 ? '2-digit' : undefined,
        hour12: false,
    })
        .format(now)
        .replaceAll('.', ':');

    const date = new Intl.DateTimeFormat('id-ID', {
        timeZone: companyTimezone(),
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(now);

    return { now, time, date };
}
