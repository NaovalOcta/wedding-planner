type GuardState = 'clean' | 'dirty' | 'pending';
type GuardSupplier = () => GuardState;

export function createDrawerGuard() {
    let serial = 0;
    let current: number | null = null;
    let guarded = false;
    let snapshot: GuardState = 'clean';
    let registration: { supplier: GuardSupplier } | null = null;

    function isCurrent(token: number) {
        return current === token;
    }

    function getState(token: number): GuardState {
        if (!isCurrent(token) || !guarded) return 'clean';
        return registration?.supplier() ?? snapshot;
    }

    function complete(token: number) {
        if (!isCurrent(token)) return false;
        current = null;
        registration = null;
        snapshot = 'clean';
        return true;
    }

    return {
        open(guard = false) {
            current = ++serial;
            guarded = guard;
            snapshot = 'clean';
            registration = null;
            return current;
        },
        isCurrent,
        getState,
        update(token: number, state: { dirty: boolean; pending: boolean }) {
            if (isCurrent(token)) {
                snapshot = state.pending ? 'pending' : state.dirty ? 'dirty' : 'clean';
            }
        },
        protect(token: number, supplier: GuardSupplier) {
            if (!isCurrent(token) || !guarded) return () => {};
            const entry = { supplier };
            registration = entry;
            return () => {
                if (isCurrent(token) && registration === entry) {
                    registration = null;
                }
            };
        },
        close(token: number, confirm: () => boolean) {
            if (!isCurrent(token)) return false;
            const state = getState(token);
            if (state === 'pending' || (state === 'dirty' && !confirm())) {
                return false;
            }
            if (!isCurrent(token) || getState(token) === 'pending') return false;
            return complete(token);
        },
        complete,
    };
}
