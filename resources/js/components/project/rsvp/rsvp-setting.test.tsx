import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import RsvpSetting from '@/pages/project/rsvp/rsvp-setting';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    useForm: (data: Record<string, unknown>) => ({
        data,
        errors: {},
        processing: false,
        setData: vi.fn(),
        patch: vi.fn(),
    }),
}));

const baseProps = (
    manage: boolean,
    invitationState: 'active' | 'not_generated' | 'unavailable',
) => ({
    weddingId: '1',
    planningCycleVersion: '1',
    settings: {
        max_pax_per_rsvp: 4,
        capacity: 100,
        rsvp_deadline_days_before: 15,
    },
    invitation: manage
        ? {
              state: invitationState,
              generation: invitationState === 'not_generated' ? 0 : 1,
              expires_at: '2026-11-30T17:00:00+00:00',
              can_generate: invitationState === 'not_generated',
              can_copy: invitationState === 'active',
              can_regenerate: invitationState !== 'unavailable',
          }
        : null,
    invitationTemplates: {
        generate: '/weddings/1/guest-invitation',
        copy: '/weddings/1/guest-invitation/copy',
        regenerate: '/weddings/1/guest-invitation/regenerate',
    },
    updateSettingsTemplate: '/weddings/1/rsvp-settings',
    permissions: {
        manage,
        capabilities: {
            view: true,
            updateSettings: manage,
            copyLink: manage,
            regenerateLink: manage,
        },
    },
});

test('owner sees invitation controls and aggregate settings without a plaintext link', () => {
    const html = renderToStaticMarkup(
        <RsvpSetting {...baseProps(true, 'active')} />,
    );
    expect(html).toContain('RSVP Settings');
    expect(html).toContain('Link Aktif');
    expect(html).toContain('Save Setting');
    expect(html).toContain('Copy Link');
    expect(html).toContain('Regenerate Link');
    expect(html).not.toContain('Generate Link');
    expect(html).toContain('Maximum Pax Per Invite');
    // The shared props must never carry the plaintext link.
    expect(html).not.toMatch(/guest-invitations\/[A-Za-z0-9_-]{20,}/);
});

test('owner without a generated link sees the first-cycle recovery button', () => {
    const html = renderToStaticMarkup(
        <RsvpSetting {...baseProps(true, 'not_generated')} />,
    );
    expect(html).toContain('Belum Dibuat');
    expect(html).toContain('Generate Link');
});

test('member sees read-only settings and no invitation controls or save button', () => {
    const html = renderToStaticMarkup(
        <RsvpSetting {...baseProps(false, 'active')} />,
    );
    expect(html).not.toContain('Save Setting');
    expect(html).not.toContain('Copy Link');
    expect(html).not.toContain('Regenerate Link');
    expect(html).not.toContain('Link Aktif');
    expect(html).toContain('Hanya pemilik Wedding');
    expect(html).toContain('RSVP Settings');
});

test('only limited capacity renders a required input with linked help', () => {
    const props = baseProps(true, 'active');
    const limited = renderToStaticMarkup(<RsvpSetting {...props} />);
    expect(limited).toContain('aria-describedby="capacity-help"');
    expect(limited).toMatch(/<input[^>]*id="capacity"[^>]*required|<input[^>]*required[^>]*id="capacity"/);
    expect(limited).toContain('Jika tidak diaktifkan, kapasitas tidak dibatasi.');

    const unlimited = renderToStaticMarkup(
        <RsvpSetting {...props} settings={{ ...props.settings, capacity: 0 }} />,
    );
    expect(unlimited).not.toContain('id="capacity"');
    expect(unlimited).toContain('aria-describedby="capacity-help"');
});
