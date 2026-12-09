/**
 * IndexedDB-backed queue for offline punches.
 *
 * A punch is only queued when the network request cannot be made at all. The
 * server remains the source of truth: a queued punch is shown as "waiting for
 * connection" and is never treated as accepted until the server confirms it.
 *
 * Each record keeps the captured selfie Blob so the signed multipart payload
 * can be rebuilt on replay. The device token is stored alongside it because the
 * HMAC key must be available when the queue is flushed.
 */
export interface QueuedPunch {
    id: string;
    type: 'in' | 'out';
    /** Original capture time, used for display only. */
    capturedAt: string;
    latitude: number;
    longitude: number;
    accuracyM: number | null;
    qrToken: string | null;
    deviceToken: string;
    selfie: Blob;
    queuedAt: number;
}

const DB_NAME = 'hadir-offline';
const STORE = 'punches';
const DB_VERSION = 1;

function hasIndexedDb(): boolean {
    return typeof indexedDB !== 'undefined';
}

function openDb(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        request.onupgradeneeded = () => {
            const db = request.result;
            if (!db.objectStoreNames.contains(STORE)) {
                db.createObjectStore(STORE, { keyPath: 'id' });
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error ?? new Error('IndexedDB tidak tersedia.'));
    });
}

function transaction<T>(mode: IDBTransactionMode, run: (store: IDBObjectStore) => IDBRequest<T>): Promise<T> {
    return openDb().then(
        (db) =>
            new Promise<T>((resolve, reject) => {
                const tx = db.transaction(STORE, mode);
                const request = run(tx.objectStore(STORE));
                request.onsuccess = () => resolve(request.result);
                request.onerror = () => reject(request.error ?? new Error('Operasi antrean gagal.'));
                tx.oncomplete = () => db.close();
                tx.onerror = () => reject(tx.error ?? new Error('Transaksi antrean gagal.'));
            }),
    );
}

/** Remove expired records before reading or writing the queue. */
async function prune(ttlHours: number): Promise<void> {
    if (!hasIndexedDb()) return;
    const now = Date.now();
    const ttlMs = ttlHours * 60 * 60 * 1000;
    const all = await listAll();
    await Promise.all(all.filter((item) => now - item.queuedAt > ttlMs).map((item) => removeQueued(item.id)));
}

async function listAll(): Promise<QueuedPunch[]> {
    try {
        const result = await transaction<QueuedPunch[]>('readonly', (store) => store.getAll() as IDBRequest<QueuedPunch[]>);
        return result.sort((a, b) => a.queuedAt - b.queuedAt);
    } catch {
        return [];
    }
}

export async function listQueued(ttlHours = 24): Promise<QueuedPunch[]> {
    if (!hasIndexedDb()) return [];
    await prune(ttlHours);
    return listAll();
}

export async function queuedCount(ttlHours = 24): Promise<number> {
    return (await listQueued(ttlHours)).length;
}

/**
 * Persist a punch. Returns `false` when the local queue is full, so callers can
 * tell the employee to reconnect rather than pretending the punch was saved.
 */
export async function enqueue(punch: QueuedPunch, max: number, ttlHours: number): Promise<boolean> {
    if (!hasIndexedDb()) return false;
    const existing = await listQueued(ttlHours);
    if (existing.length >= max) return false;
    await transaction('readwrite', (store) => store.put(punch));
    return true;
}

export async function removeQueued(id: string): Promise<void> {
    if (!hasIndexedDb()) return;
    try {
        await transaction('readwrite', (store) => store.delete(id));
    } catch {
        // A failed cleanup is retried on the next flush; never block the UI.
    }
}

export async function clearQueued(): Promise<void> {
    if (!hasIndexedDb()) return;
    try {
        await transaction('readwrite', (store) => store.clear());
    } catch {
        // ignore
    }
}

export { hasIndexedDb };
