import { usePage } from '@inertiajs/react';
import type { NavigationContext } from '@/types/navigation';

/**
 * Read the server-authoritative planning cycle epoch from the shared
 * navigation context. Pages outside a Wedding context receive an empty
 * string and writers will fail closed with a 422/409.
 */
export function usePlanningCycleVersion(): string {
    const page = usePage<{
        navigationContext?: NavigationContext | null;
    }>() as { props?: { navigationContext?: NavigationContext | null } } | undefined;

    return page?.props?.navigationContext?.planningCycleVersion ?? '';
}
