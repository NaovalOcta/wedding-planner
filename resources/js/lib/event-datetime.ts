/**
 * Wall-time conversion helpers for the Event surface.
 *
 * The backend persists DATETIME(0) in UTC and exposes Asia/Jakarta wall
 * time at seconds precision. Browser timezone must never influence these
 * conversions: instants are converted with explicit offset arithmetic and
 * Jakarta naive input is validated as plain calendar fields.
 */

const WIB_OFFSET_MINUTES = 7 * 60;
const MINUTE_MS = 60 * 1000;

function isLeapYear(year: number): boolean {
    return (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0;
}

function daysInMonth(year: number, month: number): number {
    const lengths = [
        31,
        isLeapYear(year) ? 29 : 28,
        31,
        30,
        31,
        30,
        31,
        31,
        30,
        31,
        30,
        31,
    ];

    return lengths[month - 1] ?? 0;
}

function isValidParts(
    year: number,
    month: number,
    day: number,
    hour: number,
    minute: number,
    second: number,
): boolean {
    return (
        Number.isInteger(year) &&
        year >= 1000 &&
        year <= 9999 &&
        month >= 1 &&
        month <= 12 &&
        day >= 1 &&
        day <= daysInMonth(year, month) &&
        hour >= 0 &&
        hour <= 23 &&
        minute >= 0 &&
        minute <= 59 &&
        second >= 0 &&
        second <= 59
    );
}

const INSTANT_PATTERN =
    /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:Z|([+-])(\d{2}):(\d{2}))?$/;

function pad2(value: number): string {
    return String(value).padStart(2, '0');
}

function formatInstantParts(date: Date): string {
    return [
        `${String(date.getUTCFullYear()).padStart(4, '0')}-${pad2(date.getUTCMonth() + 1)}-${pad2(date.getUTCDate())}`,
        `T${pad2(date.getUTCHours())}:${pad2(date.getUTCMinutes())}:${pad2(date.getUTCSeconds())}`,
    ].join('');
}

/**
 * Convert a backend instant (`YYYY-MM-DDTHH:mm:ss±HH:mm` or `Z`) to the
 * Jakarta wall-time input shape `YYYY-MM-DDTHH:mm:ss`. Returns an empty
 * string for null so optional schedule fields stay empty instead of
 * defaulting to the current time.
 */
export function toWibInput(value: string | null): string {
    if (value === null) {
        return '';
    }
    const match = INSTANT_PATTERN.exec(value);
    if (!match) {
        throw new Error(
            'Unsupported Event timestamp; expected seconds precision without fractional seconds.',
        );
    }
    const [
        ,
        year,
        month,
        day,
        hour,
        minute,
        second,
        sign,
        offsetHour,
        offsetMinute,
    ] = match;
    const parts = [
        Number(year),
        Number(month),
        Number(day),
        Number(hour),
        Number(minute),
        Number(second),
    ] as const;
    if (!isValidParts(...parts)) {
        throw new Error(
            'Unsupported Event timestamp; the calendar value is not valid.',
        );
    }
    let offsetMinutes = 0;
    if (sign) {
        const offsetTotal = Number(offsetHour) * 60 + Number(offsetMinute);
        if (Number(offsetHour) > 14 || Number(offsetMinute) > 59) {
            throw new Error(
                'Unsupported Event timestamp; the offset is out of range.',
            );
        }
        offsetMinutes = sign === '-' ? -offsetTotal : offsetTotal;
    }
    const utcMs =
        Date.UTC(
            parts[0],
            parts[1] - 1,
            parts[2],
            parts[3],
            parts[4],
            parts[5],
        ) -
        offsetMinutes * MINUTE_MS;
    const wibMs = utcMs + WIB_OFFSET_MINUTES * MINUTE_MS;

    return formatInstantParts(new Date(wibMs));
}

export type FromWibInputResult =
    | { ok: true; value: string | null }
    | { ok: false; error: string };

const NAIVE_PATTERN = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?$/;

/**
 * Validate Jakarta naive editor input. Empty input clears the field
 * (explicit null); valid input is normalized to seconds precision for the
 * backend `YYYY-MM-DDTHH:mm:ss` grammar. Invalid input is returned with an
 * error and the caller must keep the user's input untouched.
 */
export function fromWibInput(value: string): FromWibInputResult {
    const trimmed = value.trim();
    if (trimmed === '') {
        return { ok: true, value: null };
    }
    const match = NAIVE_PATTERN.exec(trimmed);
    if (!match) {
        return {
            ok: false,
            error: 'Gunakan format YYYY-MM-DDTHH:mm:ss (contoh 2026-11-18T10:00:00).',
        };
    }
    const [, year, month, day, hour, minute, second] = match;
    const parts = [
        Number(year),
        Number(month),
        Number(day),
        Number(hour),
        Number(minute),
        Number(second ?? '0'),
    ] as const;
    if (!isValidParts(...parts)) {
        return {
            ok: false,
            error: 'Tanggal atau jam tidak valid. Periksa kembali isian Anda.',
        };
    }

    return {
        ok: true,
        value: `${year}-${month}-${day}T${hour}:${minute}:${pad2(parts[5])}`,
    };
}

const MONTHS_SHORT = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'Mei',
    'Jun',
    'Jul',
    'Agu',
    'Sep',
    'Okt',
    'Nov',
    'Des',
];

function displayParts(value: string): { date: string; time: string } | null {
    let wall: string;
    try {
        wall = toWibInput(value);
    } catch {
        return null;
    }
    if (wall === '') {
        return null;
    }
    const [date, time] = wall.split('T');
    const [year, month, day] = date.split('-').map(Number);
    if (!isValidParts(year, month, Number(day), 0, 0, 0)) {
        return null;
    }

    return {
        date: `${pad2(Number(day))} ${MONTHS_SHORT[month - 1]} ${year}`,
        time,
    };
}

/** Format an instant as `dd MMM yyyy HH:mm:ss` in WIB, locale-independent. */
export function formatWibDateTime(value: string): string {
    const parts = displayParts(value);

    return parts ? `${parts.date} ${parts.time}` : value;
}

/** Format an instant as `dd MMM yyyy` in WIB, locale-independent. */
export function formatWibDate(value: string): string {
    const parts = displayParts(value);

    return parts ? parts.date : value;
}
