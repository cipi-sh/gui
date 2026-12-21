import { useCallback, useEffect, useRef, useState } from 'react';

import { t } from '@/lib/i18n';

export type UploadTarget = { startUrl: string; chunkUrl: string; cancelUrl: string; server: number; maxSize: number; maxLabel: string; chunkSize: number };

function xsrf(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export function humanBytes(bytes: number): string {
    if (bytes >= 1073741824) {
        return `${(bytes / 1073741824).toFixed(bytes >= 10737418240 ? 0 : 1)} GB`;
    }
    if (bytes >= 1048576) {
        return `${(bytes / 1048576).toFixed(bytes >= 104857600 ? 0 : 1)} MB`;
    }
    if (bytes >= 1024) {
        return `${Math.round(bytes / 1024)} KB`;
    }

    return `${bytes} B`;
}

class UploadFailure extends Error {
    constructor(
        message: string,
        public status = 0,
    ) {
        super(message);
    }
}

/**
 * The browser side of a dump upload: the file is cut into chunks and posted
 * one at a time to the panel, which hands each on to the server. Nothing here
 * trusts the file name or the size: the server checks both, and the content
 * against the name. `done(id)` is called when every chunk is there.
 */
export function useDumpUpload(target: UploadTarget | null, done: (uploadId: string) => Promise<unknown>) {
    const [file, setFile] = useState<File | null>(null);
    const [error, setError] = useState('');
    const [state, setState] = useState<'idle' | 'uploading' | 'restoring'>('idle');
    const [sent, setSent] = useState(0);
    // The upload under way; a stop, or a newer upload, makes the earlier one stale.
    const run = useRef(0);
    const uploadId = useRef<string | null>(null);
    const controller = useRef<AbortController | null>(null);
    const stateRef = useRef(state);
    stateRef.current = state;

    const tooLarge = !!file && !!target && target.maxSize > 0 && file.size > target.maxSize;
    const wrongType = !!file && !/\.sql(\.gz)?$/i.test(file.name);
    const busy = state !== 'idle';
    const ready = !!file && !!target && !tooLarge && !wrongType && !busy;
    const percent = file && file.size > 0 ? Math.min(100, Math.round((sent / file.size) * 100)) : 0;

    const post = async (url: string, body: FormData | Record<string, unknown>): Promise<any> => {
        const form = body instanceof FormData;
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            signal: controller.current?.signal,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf(), ...(form ? {} : { 'Content-Type': 'application/json' }) },
            body: form ? (body as FormData) : JSON.stringify(body),
        });
        let json: any = null;
        try {
            json = await response.json();
        } catch {
            json = null;
        }
        if (!response.ok) {
            const message =
                response.status === 419
                    ? t('The page expired. Reload it and try again.')
                    : json && (json.error || json.message)
                      ? json.error || json.message
                      : response.status === 413
                        ? t('The panel refused the chunk as too large (HTTP 413). Lower CIPI_GUI_DB_UPLOAD_CHUNK_MB.')
                        : t('The upload failed (HTTP :status).', { status: response.status });
            throw new UploadFailure(message, response.status);
        }

        return json && json.data ? json.data : {};
    };

    // Tell the server to delete an upload nobody will finish.
    const forget = (id: string | null) => {
        if (!id || !target) {
            return;
        }
        void fetch(`${target.cancelUrl.replace('__ID__', encodeURIComponent(id))}?server=${encodeURIComponent(target.server)}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            keepalive: true,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrf() },
        }).catch(() => undefined);
    };
    const discard = () => {
        const id = uploadId.current;
        uploadId.current = null;
        forget(id);
    };

    // One chunk, tried up to three times. A 409 that says the server already expects the next one means an earlier try did arrive: carry on.
    const sendChunk = async (url: string, blob: Blob, index: number) => {
        for (let attempt = 1; ; attempt++) {
            const form = new FormData();
            form.append('server', String(target!.server));
            form.append('index', String(index));
            form.append('chunk', blob, 'chunk.bin');
            try {
                await post(url, form);

                return;
            } catch (failure: any) {
                if (failure?.name === 'AbortError') {
                    throw failure;
                }
                if (failure?.status === 409 && new RegExp(`next one is ${index + 1}\\b`).test(failure.message || '')) {
                    return;
                }
                const retry = !failure?.status || failure.status >= 500;
                if (!retry || attempt >= 3) {
                    throw failure;
                }
                await new Promise((resolve) => setTimeout(resolve, 800 * attempt));
            }
        }
    };

    const send = async () => {
        if (!ready || !file || !target) {
            return;
        }
        setError('');
        setSent(0);
        setState('uploading');
        controller.current = new AbortController();
        // A stopped upload is not over at once: a chunk already answered still resolves, and the abort of the one in flight
        // arrives a moment later. Whatever a stale run finds after an await, it leaves alone — above all the restore.
        const mine = ++run.current;
        const stale = () => mine !== run.current;
        try {
            const started = await post(target.startUrl, { server: target.server, filename: file.name, size: file.size });
            if (stale()) {
                forget(started.upload_id);

                return;
            }
            uploadId.current = started.upload_id;
            const chunkSize = Math.max(1, Math.min(started.chunk_size || target.chunkSize, target.chunkSize));
            const url = target.chunkUrl.replace('__ID__', encodeURIComponent(started.upload_id));
            let index = 0;
            for (let offset = 0; offset < file.size; offset += chunkSize, index++) {
                await sendChunk(url, file.slice(offset, Math.min(file.size, offset + chunkSize)), index);
                if (stale()) {
                    return;
                }
                setSent(Math.min(file.size, offset + chunkSize));
            }
            setState('restoring');
            const id = uploadId.current;
            uploadId.current = null; // the server's from here on: the restore job deletes it
            await done(id!);
            if (stale()) {
                return;
            }
            setState('idle');
        } catch (failure: any) {
            if (stale()) {
                return;
            }
            setState('idle');
            setError(failure?.name === 'AbortError' ? '' : failure?.message || t('The upload failed.'));
            discard();
        }
    };

    const cancel = useCallback(() => {
        if (stateRef.current !== 'uploading') {
            return;
        }
        run.current++; // the run under way is stale from here on
        controller.current?.abort();
        discard();
        setSent(0);
        setState('idle');
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [target]);

    // The dialog was closed (Escape, the X) while a dump was on its way: stop it.
    useEffect(() => cancel, [cancel]);

    return {
        file,
        pick: (next: File | null) => {
            setFile(next);
            setError('');
            setSent(0);
            setState('idle');
        },
        error,
        setError,
        state,
        sent,
        percent,
        tooLarge,
        wrongType,
        busy,
        ready,
        send,
        cancel,
    };
}
