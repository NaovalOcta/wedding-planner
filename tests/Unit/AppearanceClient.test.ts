import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    readFileSync,
    writeFileSync,
    mkdtempSync,
    unlinkSync,
    rmdirSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const ts = require('typescript');
const React = require('react');
const { renderToString } = require('react-dom/server');
function moduleUnderTest() {
    const source = readFileSync(
        new URL('../../resources/js/hooks/use-appearance.tsx', import.meta.url),
        'utf8',
    );
    const output = ts.transpileModule(source, {
        compilerOptions: {
            module: ts.ModuleKind.CommonJS,
            jsx: ts.JsxEmit.ReactJSX,
        },
    }).outputText;
    const dir = mkdtempSync(join(tmpdir(), 'ctm-appearance-'));
    const file = join(dir, 'appearance.cjs');
    writeFileSync(
        file,
        output.replace(
            'require("react")',
            `require(${JSON.stringify(require.resolve('react'))})`,
        ),
    );
    try {
        return require(file);
    } finally {
        unlinkSync(file);
        rmdirSync(dir);
    }
}
test('server appearance and unsupported updates always resolve to light', () => {
    const subject = moduleUnderTest();
    let appearance: any;
    function Probe() {
        appearance = subject.useAppearance();
        return React.createElement(
            'span',
            null,
            appearance.appearance + ':' + appearance.resolvedAppearance,
        );
    }
    assert.equal(
        renderToString(React.createElement(Probe)),
        '<span>light:light</span>',
    );
    appearance.updateAppearance('dark');
    assert.equal(
        renderToString(React.createElement(Probe)),
        '<span>light:light</span>',
    );
});
test('initialization ignores legacy preferences and never subscribes to OS appearance', () => {
    let dark = true,
        scheme = 'dark';
    Object.assign(globalThis, {
        window: {
            matchMedia() {
                throw new Error('OS detection must be disabled');
            },
        },
        localStorage: {
            getItem() {
                return 'dark';
            },
            setItem() {
                throw new Error('Storage migration is unnecessary');
            },
        },
        document: {
            documentElement: {
                classList: {
                    remove(name: string) {
                        if (name === 'dark') dark = false;
                    },
                    toggle(_name: string, value: boolean) {
                        dark = value;
                    },
                },
                style: {
                    get colorScheme() {
                        return scheme;
                    },
                    set colorScheme(value: string) {
                        scheme = value;
                    },
                },
            },
        },
    });
    try {
        moduleUnderTest().initializeTheme();
        assert.equal(dark, false);
        assert.equal(scheme, 'light');
    } finally {
        delete (globalThis as any).window;
        delete (globalThis as any).document;
        delete (globalThis as any).localStorage;
    }
});
