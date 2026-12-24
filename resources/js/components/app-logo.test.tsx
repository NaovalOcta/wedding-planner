import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import AppLogo from '@/components/app-logo';
import ProjectAppLogo from '@/components/project/app-logo';

test('renders the original brand lockup in expanded sidebars', () => {
    const accountLogo = renderToStaticMarkup(<AppLogo sidebar />);
    const weddingLogo = renderToStaticMarkup(<ProjectAppLogo sidebar />);

    for (const markup of [accountLogo, weddingLogo]) {
        expect(markup).toContain('size-10');
        expect(markup).toContain('overflow-hidden');
        expect(markup).toContain('min-w-22');
        expect(markup).toContain('Eternia');
        expect(markup).toContain('Wedding Planner');
        expect(markup).toContain('text-base');
        expect(markup).toContain('font-semibold');
        expect(markup).toContain('text-xs text-muted-foreground');
    }
});

test('keeps sidebar marks compact and labels hidden when collapsed', () => {
    const accountLogo = renderToStaticMarkup(
        <AppLogo sidebar compact />,
    );
    const weddingLogo = renderToStaticMarkup(
        <ProjectAppLogo sidebar compact />,
    );

    for (const markup of [accountLogo, weddingLogo]) {
        expect(markup).toContain('size-5');
        expect(markup).toContain('aria-hidden="true"');
        expect(markup).not.toContain('Eternia');
        expect(markup).not.toContain('Wedding Planner');
    }
});

test('preserves the existing header lockup by default', () => {
    const accountLogo = renderToStaticMarkup(<AppLogo />);
    const weddingLogo = renderToStaticMarkup(<ProjectAppLogo />);

    expect(accountLogo).toContain('Wedding Planner');
    expect(weddingLogo).toContain('Wedding Planner');
    expect(accountLogo).not.toContain('Eternia');
    expect(weddingLogo).not.toContain('Eternia');
});
