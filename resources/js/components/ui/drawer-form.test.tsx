import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import DrawerForm, { lockBodyScroll } from './drawer-form';

function renderDrawer(): string {
    return renderToStaticMarkup(
        <DrawerForm isOpen onClose={() => {}} title="Panel">
            <input id="field" />
        </DrawerForm>,
    );
}

test('drawer constrains its content into an internal scroll port', () => {
    const markup = renderDrawer();

    expect(markup).toContain('flex-col');
    expect(markup).toContain('overflow-hidden');
    expect(markup).toContain('min-h-0');
    expect(markup).toContain('flex-1');
    expect(markup).toContain('overflow-y-auto');
    expect(markup).toContain('overscroll-contain');
});

test('lockBodyScroll hides body overflow, compensates the scrollbar and restores the previous inline styles', () => {
    const body = { style: { overflow: '', paddingRight: '' } } as unknown as HTMLElement;

    const restore = lockBodyScroll(body, 15);

    expect(body.style.overflow).toBe('hidden');
    expect(body.style.paddingRight).toBe('15px');

    restore();

    expect(body.style.overflow).toBe('');
    expect(body.style.paddingRight).toBe('');
});

test('lockBodyScroll preserves inline styles that existed before the drawer opened', () => {
    const body = { style: { overflow: 'auto', paddingRight: '4px' } } as unknown as HTMLElement;

    const restore = lockBodyScroll(body, 0);

    expect(body.style.overflow).toBe('hidden');
    expect(body.style.paddingRight).toBe('4px');

    restore();

    expect(body.style.overflow).toBe('auto');
    expect(body.style.paddingRight).toBe('4px');
});
