export type AccountRequestFailure = {
    message: string;
    unknownOutcome: boolean;
    retryAfterMilliseconds?: number;
};

export function accountRequestFailure(response: {
    status: number;
    data: unknown;
    headers?: Record<string, string>;
}): AccountRequestFailure | null {
    if (
        response.status === 503 &&
        response.data ===
            'Permintaan belum dapat diproses. Silakan coba kembali.'
    ) {
        const header = Object.entries(response.headers ?? {}).find(
            ([name]) => name.toLowerCase() === 'retry-after',
        )?.[1];
        const retryAfterMilliseconds = retryAfterDuration(header);
        return {
            message: response.data,
            unknownOutcome: false,
            ...(retryAfterMilliseconds === null
                ? {}
                : { retryAfterMilliseconds }),
        };
    }
    if (response.status >= 500) {
        return unknownAccountRequestOutcome();
    }
    return null;
}

function retryAfterDuration(value: string | undefined): number | null {
    if (!value) {
        return null;
    }
    const header = value.trim();
    let duration: number;
    if (/^\d+$/.test(header)) {
        duration = Number(header) * 1000;
    } else {
        const timestamp = Date.parse(header);
        if (
            !Number.isFinite(timestamp) ||
            new Date(timestamp).toUTCString() !== header
        ) {
            return null;
        }
        duration = Math.max(0, timestamp - Date.now());
    }
    // Reject durations outside the platform's timeout range instead of inventing
    // a shorter server cooldown or overflowing into an immediate retry.
    return Number.isSafeInteger(duration) &&
        duration >= 0 &&
        duration <= 2147483647
        ? duration
        : null;
}

export function unknownAccountRequestOutcome(): AccountRequestFailure {
    return {
        message:
            'Status permintaan belum dapat dipastikan\n\nMuat ulang pengaturan untuk memeriksa kondisi akun sebelum mencoba kembali.',
        unknownOutcome: true,
    };
}
