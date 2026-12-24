import type { ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import EventForm from './event-form';
import { eventFormStatuses } from '@/types/project/event';

vi.mock('@inertiajs/react', () => ({
    Form: ({ children, ...props }: { children: ReactNode }) => (
        <form {...props}>{children}</form>
    ),
}));
vi.mock('@/components/ui/select', () => ({
    Select: ({ children }: { children: ReactNode }) => <div>{children}</div>,
    SelectTrigger: ({ children }: { children: ReactNode }) => (
        <div>{children}</div>
    ),
    SelectValue: () => null,
    SelectContent: ({ children }: { children: ReactNode }) => (
        <div>{children}</div>
    ),
    SelectItem: ({
        value,
        children,
    }: {
        value: string;
        children: ReactNode;
    }) => <option value={value}>{children}</option>,
}));

test('event form keeps its existing status choices', () => {
    const html = renderToStaticMarkup(<EventForm close={() => {}} />);

    expect(eventFormStatuses).toEqual([
        'planned',
        'finished',
        'pending',
        'canceled',
    ]);
    expect(html.match(/<option/g)).toHaveLength(3);
    expect(html).toContain('value="planned"');
    expect(html).toContain('value="pending"');
    expect(html).toContain('value="canceled"');
    expect(html).not.toContain('value="finished"');
    expect(html).toContain('Status');
});
