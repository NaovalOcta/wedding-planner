import { assertWeddingIdString } from '@/lib/event-routes';
import type { NavigationContext } from '@/types/navigation';

/**
 * Read the exact string Wedding scope from the shared navigation context.
 * Returns null (fail closed) unless the context is a ready wedding-dashboard
 * scope carrying a well-formed, unsigned, in-range decimal identifier.
 */
export function scopedWeddingId(
    context: NavigationContext | null | undefined,
): string | null {
    if (
        context?.state !== 'ready' ||
        context.origin !== 'wedding-dashboard' ||
        typeof context.weddingId !== 'string'
    ) {
        return null;
    }
    try {
        return assertWeddingIdString(context.weddingId);
    } catch {
        return null;
    }
}

/** Accept only same-origin absolute paths; never synthesize external URLs. */
export function safeInternalPath(path: unknown): string | null {
    if (
        typeof path !== 'string' ||
        !path.startsWith('/') ||
        path.startsWith('//') ||
        path.includes('\\')
    ) {
        return null;
    }

    return path;
}
