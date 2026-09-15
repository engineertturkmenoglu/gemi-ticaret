// Minimal IndexedDB store for queued field captures. Each item:
// { id (client UUID), operation, kind: 'load'|'arrival', payload, status: 'pending'|'synced'|'failed',
//   error, createdAt, syncedAt, server }
const DB_NAME = 'cargoflow-capture';
const STORE = 'queue';

function open() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, 1);
        request.onupgradeneeded = () => {
            const store = request.result.createObjectStore(STORE, { keyPath: 'id' });
            store.createIndex('operation', 'operation');
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function tx(mode, work) {
    const db = await open();
    return new Promise((resolve, reject) => {
        const transaction = db.transaction(STORE, mode);
        const result = work(transaction.objectStore(STORE));
        transaction.oncomplete = () => resolve(result && 'result' in result ? result.result : result);
        transaction.onerror = () => reject(transaction.error);
    });
}

export const captureQueue = {
    put: (item) => tx('readwrite', (store) => store.put(item)),
    get: (id) => tx('readonly', (store) => store.get(id)),
    remove: (id) => tx('readwrite', (store) => store.delete(id)),
    async forOperation(operation) {
        const db = await open();
        return new Promise((resolve, reject) => {
            const request = db.transaction(STORE).objectStore(STORE).index('operation').getAll(operation);
            request.onsuccess = () => resolve(request.result.sort((a, b) => a.createdAt.localeCompare(b.createdAt)));
            request.onerror = () => reject(request.error);
        });
    },
};
