export function guestRoute(template: string, guestId: string): string {
    const max = '9223372036854775807';
    if (
        !/^[1-9][0-9]*$/.test(guestId) ||
        guestId.length > max.length ||
        (guestId.length === max.length && guestId > max)
    ) {
        throw new Error('Invalid guest identifier');
    }
    if (template.split('__GUEST__').length !== 2) {
        throw new Error('Invalid guest route template');
    }
    return template.replace('__GUEST__', guestId);
}
