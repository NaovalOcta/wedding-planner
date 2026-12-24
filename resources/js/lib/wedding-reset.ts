export const WEDDING_RESET_CONFIRMATION = 'RESET';

/** The comparison is intentionally exact: only the literal RESET counts. */
export function weddingResetConfirmationMatches(value: string): boolean {
    return value === WEDDING_RESET_CONFIRMATION;
}

export type WeddingResetSubmission = {
    confirmation: string;
    expectedCycle: string;
    processing: boolean;
};

/**
 * Duplicate submissions are blocked while a request is in flight; an empty
 * or malformed epoch is never authoritative enough to enable progress.
 */
export function weddingResetSubmitDisabled({
    confirmation,
    expectedCycle,
    processing,
}: WeddingResetSubmission): boolean {
    return (
        processing ||
        expectedCycle === '' ||
        !weddingResetConfirmationMatches(confirmation)
    );
}

/** Stable payload sent with every attempt; the epoch never mutates between retries. */
export function weddingResetPayload(
    confirmation: string,
    expectedCycle: string,
): { confirmation: string; expected_cycle: string } {
    return { confirmation, expected_cycle: expectedCycle };
}

export const WEDDING_RESET_REMOVALS = [
    'Tamu undangan, respon RSVP, dan riwayat konfirmasi',
    'Event dan rundown serta relasi Guest–Event',
    'Kategori budget custom, budget, dan expenses',
    'Vendor dan relasi ke appointment',
    'Checklist, task, appointment, dan recurrence group',
    'Undangan dan membership Member sebelumnya (Owner tetap)',
] as const;

export const WEDDING_RESET_PRESERVED = [
    'Wedding root dan data Wedding Information (nama, mempelai, tanggal, venue, estimasi)',
    'Membership Owner dan histori',
    'Akun pengguna dan sesi login',
    'Anggaran OTP/verifikasi yang ada',
] as const;
