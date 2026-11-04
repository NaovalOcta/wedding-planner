export function createDrawerGuard() {
    let serial = 0;
    let current = 0;
    let guarded = false;
    let dirty = false;
    let pending = false;
    return {
        open(guard = false) {
            current = ++serial;
            guarded = guard;
            dirty = false;
            pending = false;
            return current;
        },
        isCurrent(token: number) {
            return current === token;
        },
        update(token: number, state: { dirty: boolean; pending: boolean }) {
            if (current === token) {
                dirty = state.dirty;
                pending = state.pending;
            }
        },
        close(token: number, confirm: () => boolean) {
            if (
                current !== token ||
                (guarded && (pending || (dirty && !confirm())))
            )
                return false;
            current = 0;
            return true;
        },
        complete(token: number) {
            if (current !== token) return false;
            current = 0;
            return true;
        },
    };
}
