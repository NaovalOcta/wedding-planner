/**
 * Minimal JSON POST helper for explicit, authorized credential-style endpoints
 * (invitation copy/regenerate, removal preview). Reads the XSRF-TOKEN cookie
 * Laravel sets for web requests. Never logs or returns raw tokens to callers
 * beyond the response body.
 */
export async function postJson(
    url: string,
    payload: Record<string, unknown>,
): Promise<Response> {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    const xsrf = match ? decodeURIComponent(match[1]) : null;

    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
        },
        body: JSON.stringify(payload),
    });
}
