import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import AppLogoIcon from '@/components/app-logo-icon';
import ProjectAppLogo from '@/components/project/app-logo';

test('shared logo keeps the approved artwork and responsive medium size', () => {
    const markup = renderToStaticMarkup(<AppLogoIcon size="md" />);

    expect(markup).toContain('viewBox="0 0 1000 700"');
    expect(markup.match(/stop-color="#a8357c"/g)).toHaveLength(2);
    expect(markup).toContain('stop-color="#F27B7B"');
    expect(markup).toContain('stop-color="#EE6868"');
    expect(markup).toMatch(/class="[^"]*min-w-22[^"]*sm:min-w-40/);
    expect(markup).toContain('Eternal Vows');
    expect(markup).toContain('WEDDING PLANNER');
});

test('shared logo preserves caller classes and compact project layout', () => {
    const compactMark = renderToStaticMarkup(
        <AppLogoIcon
            size="sm"
            className="h-auto w-full min-w-0"
            aria-hidden="true"
        />,
    );

    expect(compactMark).toMatch(/class="[^"]*w-full[^"]*min-w-0/);
    expect(compactMark).not.toContain('min-w-22');
    expect(compactMark).toContain('aria-hidden="true"');

    const compactProjectLogo = renderToStaticMarkup(
        <ProjectAppLogo compact />,
    );

    expect(compactProjectLogo).toContain('size-5 shrink-0');
    expect(compactProjectLogo).toContain('aria-hidden="true"');
    expect(compactProjectLogo).not.toContain('Wedding Planner');
});
