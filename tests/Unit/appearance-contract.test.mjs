import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import ts from 'typescript';

const source = fs.readFileSync(
    new URL('../../resources/js/hooks/use-appearance.tsx', import.meta.url),
    'utf8',
);
const compiled = ts
    .transpileModule(source, {
        compilerOptions: {
            module: ts.ModuleKind.ESNext,
            target: ts.ScriptTarget.ES2022,
        },
    })
    .outputText.replace(
        /from 'react'/g,
        `from '${import.meta.resolve('react')}'`,
    );
const appearance = await import(
    'data:text/javascript;base64,' + Buffer.from(compiled).toString('base64')
);

test('initialization neutralizes stale dark and system preferences including unavailable storage', () => {
    for (const old of ['dark', 'system', 'light', 'blocked']) {
        const classes = new Set(['dark']);
        const store = new Map([['appearance', old]]);
        globalThis.localStorage = {
            getItem: (key) => store.get(key),
            setItem: (key, value) => {
                if (old === 'blocked') throw new Error('Unavailable');
                store.set(key, value);
            },
        };
        globalThis.document = {
            documentElement: {
                classList: {
                    remove: (key) => classes.delete(key),
                    toggle: (key, on) =>
                        on ? classes.add(key) : classes.delete(key),
                },
                style: {},
            },
            cookie: '',
        };
        globalThis.window = {
            matchMedia: () => ({ matches: true, addEventListener() {} }),
        };
        appearance.initializeTheme();
        assert.equal(classes.has('dark'), false);
        assert.equal(document.documentElement.style.colorScheme, 'light');
        if (old !== 'blocked') assert.equal(store.get('appearance'), 'light');
        assert.match(document.cookie, /appearance=light/);
    }
    delete globalThis.window;
    delete globalThis.document;
    delete globalThis.localStorage;
});
