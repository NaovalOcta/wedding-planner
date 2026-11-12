import { renderToStaticMarkup } from 'react-dom/server';
import type { ReactNode } from 'react';
import { expect, test, vi } from 'vite-plus/test';
import GuestDetail from '@/pages/guests/show';
const state = vi.hoisted(() => ({
    error: 'Only an expired pending grant may be reissued.',
}));
vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children }: { children: ReactNode }) => <a>{children}</a>,
    router: { post: vi.fn() },
    useForm: (data: Record<string, unknown>) => ({
        data,
        errors:
            Object.keys(data).length === 0
                ? { reconfirmation: state.error }
                : {},
        processing: false,
        setData: vi.fn(),
        post: vi.fn(),
        patch: vi.fn(),
    }),
}));
test.each(['pending', 'removed'])(
    'Guest moderation renders server rejection for %s operation',
    (status) => {
        const html = renderToStaticMarkup(
            <GuestDetail
                weddingId={1}
                guests={{
                    data: [
                        {
                            id: 2,
                            name: 'Guest',
                            phone: '+62****7890',
                            state: status,
                            rsvp: null,
                        },
                    ],
                    current_page: 1,
                    last_page: 1,
                    total: 1,
                }}
                statistics={{}}
                permissions={{ manage: true }}
                settings={{
                    max_pax_per_rsvp: 2,
                    capacity_enabled: false,
                    capacity: null,
                }}
                removalReasons={{}}
            />,
        );
        expect(html).toContain(state.error);
    },
);
