import { useEffect, useRef, useState } from 'react';

type Upload<T> = (file: File, signal: AbortSignal) => Promise<T>;

// Share the three slots across previews, stitch files and specification images.
export function useDesignUploads<T>() {
    const queue = useRef<Array<() => void>>([]);
    const active = useRef(0);
    const controller = useRef(new AbortController());
    const previews = useRef<Promise<T[]>>(Promise.resolve([]));
    const [checking, setChecking] = useState(false);
    const [error, setError] = useState('');

    useEffect(() => {
        if (controller.current.signal.aborted) controller.current = new AbortController();
        return () => controller.current.abort();
    }, []);

    const upload = (files: File[], send: Upload<T>, signal = controller.current.signal) =>
        Promise.all(
            files.map(
                (file) =>
                    new Promise<T>((resolve, reject) => {
                        const start = async () => {
                            active.current++;
                            try {
                                signal.throwIfAborted();
                                resolve(await send(file, signal));
                            } catch (failure) {
                                reject(failure);
                            } finally {
                                active.current--;
                                queue.current.shift()?.();
                            }
                        };
                        if (active.current < 3) void start();
                        else queue.current.push(start);
                    }),
            ),
        );

    const selectPreviews = (files: File[], send: Upload<T>) => {
        controller.current.abort();
        controller.current = new AbortController();
        const { signal } = controller.current;
        setError('');
        setChecking(files.length > 0);
        const invalid = files.find(
            (file) => !['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024 || !file.size,
        );
        const message =
            files.length > 20 ? 'Select up to 20 preview images.' : invalid ? `${invalid.name}: Choose a JPG, PNG or WebP image up to 5 MB.` : '';
        previews.current = message ? Promise.reject(new Error(message)) : upload(files, send, signal);
        previews.current.then(
            () => {
                if (!signal.aborted) setChecking(false);
            },
            (failure) => {
                if (!signal.aborted) {
                    setChecking(false);
                    setError(failure instanceof Error ? failure.message : 'Unable to check preview images.');
                }
            },
        );
        return previews.current;
    };

    const invalidatePreviews = () => setError('Check the preview images again before saving.');
    return { checking, error, upload, selectPreviews, previews, invalidatePreviews };
}
