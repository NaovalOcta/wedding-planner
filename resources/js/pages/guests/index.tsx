import { Head, Link, router, useForm } from '@inertiajs/react';
import { guestRoute } from '@/lib/guest-route';
import type { GuestManagementRow } from '@/types/project/guest';
export type GuestManagementProps = {
    weddingId: string;
    planningCycleVersion: string;
    guestRouteTemplates: Record<
        | 'index'
        | 'rsvpSettings'
        | 'show'
        | 'name'
        | 'override'
        | 'preview'
        | 'remove'
        | 'restore'
        | 'reissue',
        string
    >;
    guests: {
        data: GuestManagementRow[];
        current_page: number;
        last_page: number;
        total: number;
    };
    statistics: Record<string, number | boolean | null>;
    permissions: {
        manage: boolean;
        capabilities: {
            view: boolean;
            updateSettings: boolean;
            copyLink: boolean;
            regenerateLink: boolean;
            bulkRemove: boolean;
            export: boolean;
        };
    };
    settings: {
        max_pax_per_rsvp: number;
        rsvp_deadline_days_before: number;
        /** 0 means unlimited capacity. */
        capacity: number;
    };
    filters?: Record<string, string | number | null>;
};
function guestPageUrl(
    base: string,
    filters: Record<string, string | number | null>,
    page: number,
): string {
    const query = new URLSearchParams(
        Object.entries({ ...filters, page })
            .filter(([, value]) => value !== null)
            .map(([key, value]) => [key, String(value)]),
    );
    return `${base}?${query.toString()}`;
}

export default function Guests({
    planningCycleVersion,
    guestRouteTemplates,
    guests,
    statistics,
    permissions,
    settings,
    filters = {},
}: GuestManagementProps) {
    const form = useForm({ ...settings, expected_cycle: planningCycleVersion });
    return (
        <>
            <Head title="Tamu dan RSVP" />
            <h1>Tamu dan RSVP</h1>
            <dl>
                {Object.entries(statistics).map(([key, value]) => (
                    <div key={key}>
                        <dt>{key}</dt>
                        <dd>{value === null ? '—' : String(value)}</dd>
                    </div>
                ))}
            </dl>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    const data = new FormData(e.currentTarget);
                    const search = data.get('search');
                    const state = data.get('state');
                    router.get(guestRouteTemplates.index, {
                        search: typeof search === 'string' ? search : '',
                        state: typeof state === 'string' ? state : '',
                    });
                }}
            >
                <label>
                    Cari nama
                    <input name="search" defaultValue={filters.search ?? ''} />
                </label>
                <label>
                    Status
                    <select name="state" defaultValue={filters.state ?? ''}>
                        <option value="">Semua</option>
                        <option value="hadir">Hadir</option>
                        <option value="tidak_hadir">Tidak Hadir</option>
                        <option value="without_rsvp">Belum RSVP</option>
                        <option value="removed">Removed</option>
                        <option value="pending">
                            Menunggu konfirmasi ulang
                        </option>
                    </select>
                </label>
                <button>Cari</button>
            </form>
            {guests.data.length === 0 ? (
                <p>Belum ada tamu yang sesuai.</p>
            ) : (
                <ul>
                    {guests.data.map((g) => (
                        <li key={g.id}>
                            <Link
                                href={guestRoute(
                                    guestRouteTemplates.show,
                                    g.id,
                                )}
                            >
                                {g.name}
                            </Link>{' '}
                            — {g.phone} — {g.state} —{' '}
                            {g.rsvp?.attendance_status ?? 'Belum RSVP'} (
                            {g.rsvp?.pax_confirmed ?? 0})
                        </li>
                    ))}
                </ul>
            )}
            {guests.current_page > 1 && (
                <Link
                    href={guestPageUrl(
                        guestRouteTemplates.index,
                        filters,
                        guests.current_page - 1,
                    )}
                >
                    Sebelumnya
                </Link>
            )}
            {guests.current_page < guests.last_page && (
                <Link
                    href={guestPageUrl(
                        guestRouteTemplates.index,
                        filters,
                        guests.current_page + 1,
                    )}
                >
                    Berikutnya
                </Link>
            )}
            {permissions.capabilities.updateSettings && (
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.patch(guestRouteTemplates.rsvpSettings);
                    }}
                >
                    <h2>Kapasitas</h2>
                    <label>
                        Maksimum per RSVP
                        <input
                            type="number"
                            min="1"
                            max="5"
                            value={form.data.max_pax_per_rsvp}
                            onChange={(e) =>
                                form.setData(
                                    'max_pax_per_rsvp',
                                    Number(e.target.value),
                                )
                            }
                        />
                    </label>
                    <label>
                        <input
                            type="checkbox"
                            checked={form.data.capacity !== 0}
                            onChange={(e) =>
                                form.setData(
                                    'capacity',
                                    e.target.checked
                                        ? Math.max(1, form.data.capacity)
                                        : 0,
                                )
                            }
                        />
                        Batasi kapasitas total
                    </label>
                    <label>
                        Kapasitas total
                        <input
                            type="number"
                            min="1"
                            disabled={form.data.capacity === 0}
                            value={
                                form.data.capacity === 0
                                    ? ''
                                    : form.data.capacity
                            }
                            placeholder="Tidak terbatas"
                            onChange={(e) =>
                                form.setData(
                                    'capacity',
                                    e.target.value === ''
                                        ? 0
                                        : Math.max(1, Number(e.target.value)),
                                )
                            }
                        />
                    </label>
                    <p role="alert">{Object.values(form.errors).join(' ')}</p>
                    <button disabled={form.processing}>Simpan kapasitas</button>
                </form>
            )}
        </>
    );
}
