export function drawerDismissDecision(
    dirty: boolean,
    pending: boolean,
): 'close' | 'confirm' | 'block' {
    return pending ? 'block' : dirty ? 'confirm' : 'close';
}
