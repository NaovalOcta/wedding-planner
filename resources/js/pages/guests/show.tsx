import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    index,
    name,
    override,
    remove,
    restore,
    reissue,
} from '@/routes/weddings/guests';
import type { GuestManagementProps } from './index';
type Props = GuestManagementProps & {
    removalReasons: Record<string, { label: string; message: string }>;
};
export default function GuestDetail({
    weddingId,
    guests,
    permissions,
    removalReasons,
}: Props) {
    const guest = guests.data[0];
    const correction = useForm({ name: guest.name });
    const response = useForm({
        attendance_status: guest.rsvp?.attendance_status ?? 'hadir',
        pax_confirmed: guest.rsvp?.pax_confirmed ?? 1,
    });
    const moderation = useForm({ reason_code: '' });
    const restoration = useForm({});
    const reissuance = useForm({});
    const [preview, setPreview] = useState(false);
    const args: [number, number] = [weddingId, guest.id];
    return (
        <>
            <Head title={guest.name} />
            <Link href={index(weddingId)}>Tamu dan RSVP</Link>
            <h1>{guest.name}</h1>
            <p>
                {guest.phone} — {guest.state}
            </p>
            <p>
                {guest.rsvp?.attendance_status ?? 'Belum RSVP'} —{' '}
                {guest.rsvp?.pax_confirmed ?? 0} orang
            </p>
            {permissions.manage && (
                <>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            correction.patch(name.url(args));
                        }}
                    >
                        <label>
                            Koreksi nama
                            <input
                                value={correction.data.name}
                                onChange={(e) =>
                                    correction.setData('name', e.target.value)
                                }
                            />
                        </label>
                        <p role="alert">
                            {Object.values(correction.errors).join(' ')}
                        </p>
                        <button disabled={correction.processing}>
                            Simpan nama
                        </button>
                    </form>
                    {guest.state === 'active' && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                response.patch(override.url(args));
                            }}
                        >
                            <label>
                                Kehadiran
                                <select
                                    value={response.data.attendance_status}
                                    onChange={(e) => {
                                        response.setData(
                                            'attendance_status',
                                            e.target.value,
                                        );
                                        response.setData(
                                            'pax_confirmed',
                                            e.target.value === 'hadir' ? 1 : 0,
                                        );
                                    }}
                                >
                                    <option value="hadir">Hadir</option>
                                    <option value="tidak_hadir">
                                        Tidak Hadir
                                    </option>
                                </select>
                            </label>
                            <label>
                                Jumlah orang
                                <input
                                    type="number"
                                    min="0"
                                    max="5"
                                    value={response.data.pax_confirmed}
                                    onChange={(e) =>
                                        response.setData(
                                            'pax_confirmed',
                                            Number(e.target.value),
                                        )
                                    }
                                />
                            </label>
                            <p role="alert">
                                {Object.values(response.errors).join(' ')}
                            </p>
                            <button disabled={response.processing}>
                                Override RSVP
                            </button>
                        </form>
                    )}
                    <p>Status notifikasi: {guest.delivery_status}</p>
                    {guest.state === 'removed' ? (
                        <form
                            onSubmit={(event) => {
                                event.preventDefault();
                                restoration.post(restore.url(args));
                            }}
                        >
                            <p role="alert">
                                {Object.values(restoration.errors).join(' ')}
                            </p>
                            <button disabled={restoration.processing}>
                                Restore dan izinkan konfirmasi ulang
                            </button>
                        </form>
                    ) : (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (preview) {
                                    moderation.post(remove.url(args));
                                } else {
                                    setPreview(true);
                                }
                            }}
                        >
                            <label>
                                Alasan removal
                                <select
                                    required
                                    value={moderation.data.reason_code}
                                    onChange={(e) => {
                                        moderation.setData(
                                            'reason_code',
                                            e.target.value,
                                        );
                                        setPreview(false);
                                    }}
                                >
                                    <option value="">Pilih alasan</option>
                                    {Object.entries(removalReasons).map(
                                        ([code, item]) => (
                                            <option key={code} value={code}>
                                                {item.label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                            {preview && (
                                <p role="status">
                                    {
                                        removalReasons[
                                            moderation.data.reason_code
                                        ]?.message
                                    }
                                </p>
                            )}
                            <p role="alert">
                                {Object.values(moderation.errors).join(' ')}
                            </p>
                            <button disabled={moderation.processing}>
                                {preview ? 'Konfirmasi Remove' : 'Lihat pesan'}
                            </button>
                        </form>
                    )}
                    {guest.state === 'pending' && (
                        <>
                            <p>
                                Konfirmasi ulang sebelum:{' '}
                                {guest.reconfirmation_expires_at}
                            </p>
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    reissuance.post(reissue.url(args));
                                }}
                            >
                                <p role="alert">
                                    {Object.values(reissuance.errors).join(' ')}
                                </p>
                                <button disabled={reissuance.processing}>
                                    Terbitkan ulang grant yang kedaluwarsa
                                </button>
                            </form>
                        </>
                    )}
                </>
            )}
        </>
    );
}
