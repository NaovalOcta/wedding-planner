import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import {
    accountRequestFailure,
    unknownAccountRequestOutcome,
} from '@/lib/account-request-failure';
import type { AccountRequestFailure } from '@/lib/account-request-failure';

export function useAccountRequestFeedback() {
    const active = useRef(false);
    const unknownOutcome = useRef(false);
    const cooldownUntil = useRef(0);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const [cooldownActive, setCooldownActive] = useState(false);
    const [failure, setFailure] = useState<AccountRequestFailure | null>(null);
    useEffect(() => {
        const stopHttp = router.on('httpException', (event) => {
            if (!active.current) {
                return;
            }
            const result = accountRequestFailure(event.detail.response);
            if (result) {
                event.preventDefault();
                unknownOutcome.current = result.unknownOutcome;
                if (result.retryAfterMilliseconds) {
                    cooldownUntil.current =
                        Date.now() + result.retryAfterMilliseconds;
                    setCooldownActive(true);
                    if (timer.current !== null) {
                        clearTimeout(timer.current);
                    }
                    timer.current = setTimeout(() => {
                        timer.current = null;
                        cooldownUntil.current = 0;
                        setCooldownActive(false);
                    }, result.retryAfterMilliseconds);
                }
                setFailure(result);
            }
        });
        const stopNetwork = router.on('networkError', (event) => {
            if (!active.current) {
                return;
            }
            event.preventDefault();
            unknownOutcome.current = true;
            setFailure(unknownAccountRequestOutcome());
        });
        return () => {
            active.current = false;
            if (timer.current !== null) {
                clearTimeout(timer.current);
            }
            stopHttp();
            stopNetwork();
        };
    }, []);
    return {
        failure,
        cooldownActive,
        start: () => {
            if (
                active.current ||
                unknownOutcome.current ||
                cooldownUntil.current > Date.now()
            ) {
                return false;
            }
            active.current = true;
            setFailure(null);
        },
        finish: () => {
            active.current = false;
        },
    };
}
