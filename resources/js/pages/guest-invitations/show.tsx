import { Head, useHttp, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { store as requestCode, verify } from '@/routes/guest-phone-challenges';
import { own, reconfirm, store, update } from '@/routes/guest-rsvp';

type Invitation = {
    state: 'open' | 'view_only' | 'unavailable';
    wedding?: {
        title: string;
        start_date: string;
        end_date: string;
        venue: string | null;
        venue_address: string | null;
        city: string | null;
    };
    timezone?: string;
    deadline_date?: string;
    max_pax_per_rsvp?: number;
};

const STATUS_MESSAGES: Record<string, string> = {
    accepted: 'RSVP tersimpan.',
    recovered: 'RSVP tersimpan. Permintaan sebelumnya selesai diproses.',
    unchanged: 'Tidak ada perubahan pada RSVP Anda.',
};

export default function GuestInvitation({
    invitation,
    status,
}: {
    invitation: Invitation;
    status?: string | null;
}) {
    const statusMessage = status ? (STATUS_MESSAGES[status] ?? null) : null;

    return (
        <>
            <Head title={invitation.wedding?.title ?? 'Undangan'} />
            {statusMessage && <p className="border-border bg-card rounded-lg border px-4 py-3 text-sm" role="status">{statusMessage}</p>}
            {invitation.state === 'unavailable' ? (
                <h1 className="border-border bg-card rounded-xl border p-6 text-2xl font-semibold">Undangan tidak tersedia</h1>
            ) : (
                <>
                    <header className="border-border bg-card space-y-2 rounded-xl border p-5 wrap-anywhere sm:p-8">
                    <h1 className="text-3xl font-semibold tracking-tight">{invitation.wedding?.title}</h1>
                    <p>
                        {invitation.wedding?.start_date} –{' '}
                        {invitation.wedding?.end_date}
                    </p>
                    <p>{invitation.wedding?.venue}</p>
                    <p>{invitation.wedding?.venue_address}</p>
                    <p>{invitation.wedding?.city}</p>
                    <p role="status" className="text-muted-foreground pt-2 text-sm">
                        {invitation.state === 'view_only'
                            ? 'RSVP telah ditutup. Informasi undangan tetap tersedia.'
                            : 'RSVP dibuka.'}
                    </p>
                    </header>
                    <GuestResponse
                        maxPax={invitation.max_pax_per_rsvp ?? 2}
                        open={invitation.state === 'open'}
                    />
                    <p className="text-muted-foreground text-sm">
                        Batas RSVP: {invitation.deadline_date} (
                        {invitation.timezone})
                    </p>
                </>
            )}
        </>
    );
}

type OwnResponse = {
    name: string;
    state: string;
    can_reconfirm: boolean;
    can_change: boolean;
    reconfirmation_expires_at: string | null;
    attendance_status: string | null;
    pax_confirmed: number | null;
};
function GuestResponse({ maxPax, open }: { maxPax: number; open: boolean }) {
    const [purpose, setPurpose] = useState<
        'initial' | 'read' | 'change' | 'reconfirm'
    >(open ? 'initial' : 'read');
    const [challenge, setChallenge] = useState('');
    const [challengeInfo, setChallengeInfo] = useState<{
        masked_phone: string;
        expires_at: string;
        resend_available_at: string;
    } | null>(null);
    const [verified, setVerified] = useState(false);
    const [ownResponse, setOwnResponse] = useState<OwnResponse | null>(null);
    const [message, setMessage] = useState('');
    const issue = useHttp<
        { phone_number: string; purpose: string; challenge_id: string | null },
        {
            challenge_id: string;
            resend_available_at: string;
            masked_phone: string;
            expires_at: string;
        }
    >({
        phone_number: '',
        purpose: open ? 'initial' : 'read',
        challenge_id: null,
    });
    const code = useHttp<
        { challenge_id: string; code: string },
        { state: string }
    >({
        challenge_id: '',
        code: '',
    });
    const ownRead = useHttp<Record<string, never>, OwnResponse>({});
    const response = useForm({
        challenge_id: '',
        operation_id: crypto.randomUUID(),
        name: '',
        attendance_status: 'hadir',
        pax_confirmed: 1,
    });
    return (
        <section aria-labelledby="guest-rsvp-heading" className="border-border bg-card space-y-4 rounded-xl border p-5 sm:p-8">
            <h2 id="guest-rsvp-heading" className="text-xl font-semibold">RSVP</h2>
            <form
                className="grid gap-4"
                onSubmit={async (e) => {
                    e.preventDefault();
                    setVerified(false);
                    setOwnResponse(null);
                    try {
                        const result = await issue.post(requestCode.url());
                        if (!result) {
                            setMessage('Kode belum dapat dikirim. Periksa data atau coba lagi setelah jeda.');
                            return;
                        }
                        setChallenge(result.challenge_id);
                        code.setData('challenge_id', result.challenge_id);
                        response.setData('challenge_id', result.challenge_id);
                        setChallengeInfo({
                            masked_phone: result.masked_phone,
                            expires_at: result.expires_at,
                            resend_available_at: result.resend_available_at,
                        });
                        setMessage(
                            `Kode dikirim ke ${result.masked_phone}. Berlaku sampai ${result.expires_at}. Kirim ulang setelah ${result.resend_available_at}.`,
                        );
                    } catch {
                        setMessage(
                            'Kode belum dapat dikirim. Periksa data atau coba lagi setelah jeda.',
                        );
                    }
                }}
            >
                <label className="grid gap-1.5 text-sm font-medium">
                    Nomor WhatsApp Indonesia
                    <Input
                        type="tel"
                        autoComplete="tel"
                        required
                        value={issue.data.phone_number}
                        onChange={(e) =>
                            issue.setData('phone_number', e.target.value)
                        }
                    />
                </label>
                <label className="grid gap-1.5 text-sm font-medium">
                    Tujuan
                    <select
                        className="border-input bg-background focus-visible:ring-ring h-11 w-full rounded-md border px-3 focus-visible:ring-2"
                        value={purpose}
                        onChange={(e) => {
                            const value = e.target.value as typeof purpose;
                            setPurpose(value);
                            issue.setData('purpose', value);
                            setChallenge('');
                            setChallengeInfo(null);
                            setVerified(false);
                            setOwnResponse(null);
                        }}
                    >
                        {open && (
                            <>
                                <option value="initial">RSVP pertama</option>
                                <option value="change">Ubah RSVP</option>
                            </>
                        )}
                        <option value="read">Lihat RSVP sendiri</option>
                        <option value="reconfirm">
                            Konfirmasi ulang setelah Restore
                        </option>
                    </select>
                </label>
                <Button type="submit" disabled={issue.processing}>Kirim kode baru</Button>
            </form>
            <p role="status" className="text-muted-foreground text-sm wrap-anywhere empty:hidden">{message}</p>
            <p role="alert" className="text-destructive text-sm empty:hidden">{Object.values(issue.errors).join(' ')}</p>
            {challenge && challengeInfo && (
                <p role="status" className="text-muted-foreground text-sm wrap-anywhere">
                    Kode dikirim ke {challengeInfo.masked_phone}. Berlaku sampai{' '}
                    {challengeInfo.expires_at}. Kirim ulang setelah{' '}
                    {challengeInfo.resend_available_at}.
                </p>
            )}
            {challenge && (
                <form
                    className="grid gap-4"
                    onSubmit={async (e) => {
                        e.preventDefault();
                        try {
                            const verification = await code.post(verify.url());
                            if (verification?.state !== 'verified') {
                                setVerified(false);
                                setOwnResponse(null);
                                setMessage('');
                                return;
                            }
                            setVerified(true);
                            setMessage('Nomor terverifikasi.');
                            if (purpose !== 'initial') {
                                const current = await ownRead.get(own.url());
                                if (!current) {
                                    setVerified(false);
                                    setMessage('RSVP belum dapat dibaca. Minta kode baru untuk melanjutkan.');
                                    return;
                                }
                                setOwnResponse(current);
                                response.setData(
                                    'attendance_status',
                                    current.attendance_status ?? 'hadir',
                                );
                                response.setData(
                                    'pax_confirmed',
                                    current.pax_confirmed ?? 1,
                                );
                            }
                        } catch {
                            setVerified(false);
                            setChallenge('');
                            setChallengeInfo(null);
                            setOwnResponse(null);
                            setMessage(
                                'Sesi verifikasi tidak berlaku. Minta kode baru untuk melanjutkan.',
                            );
                        } finally {
                            code.reset('code');
                        }
                    }}
                >
                    <label className="grid gap-1.5 text-sm font-medium">
                        Kode enam digit
                        <Input
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            pattern="[0-9]{6}"
                            required
                            value={code.data.code}
                            onChange={(e) =>
                                code.setData('code', e.target.value)
                            }
                        />
                    </label>
                    <Button type="submit" disabled={code.processing}>Verifikasi</Button>
                    <p role="alert" className="text-destructive text-sm empty:hidden">{Object.values(code.errors).join(' ')}</p>
                </form>
            )}
            {ownResponse && (
                <p>
                    Status: {ownResponse.state} —{' '}
                    {ownResponse.attendance_status} —{' '}
                    {ownResponse.pax_confirmed ?? 0} orang{' '}
                    {ownResponse.reconfirmation_expires_at &&
                        `Konfirmasi ulang sebelum ${ownResponse.reconfirmation_expires_at}`}
                </p>
            )}
            {verified &&
                ((purpose === 'initial' && open) ||
                    (purpose === 'change' && ownResponse?.can_change) ||
                    (purpose === 'reconfirm' &&
                        ownResponse?.can_reconfirm)) && (
                    <form
                        className="grid gap-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            response.transform((data) =>
                                purpose === 'initial'
                                    ? data
                                    : {
                                          challenge_id: data.challenge_id,
                                          operation_id: data.operation_id,
                                          attendance_status:
                                              data.attendance_status,
                                          pax_confirmed: data.pax_confirmed,
                                      },
                            );
                            const options = {
                                onSuccess: () => {
                                    setVerified(false);
                                    setOwnResponse(null);
                                    setChallenge('');
                                    setChallengeInfo(null);
                                    response.setData(
                                        'operation_id',
                                        crypto.randomUUID(),
                                    );
                                    setMessage('RSVP tersimpan.');
                                },
                                onHttpException: (response: { status: number }) => {
                                    setMessage(
                                        response.status === 503
                                            ? 'Layanan pengiriman sedang tidak tersedia. Coba lagi nanti.'
                                            : 'RSVP belum dapat diproses. Muat ulang halaman atau coba lagi.',
                                    );
                                },
                            };
                            if (purpose === 'change') {
                                response.patch(update.url(), options);
                            } else {
                                response.post(
                                    purpose === 'reconfirm'
                                        ? reconfirm.url()
                                        : store.url(),
                                    options,
                                );
                            }
                        }}
                    >
                        {purpose === 'initial' && (
                            <label className="grid gap-1.5 text-sm font-medium">
                                Nama
                                <Input
                                    required
                                    value={response.data.name}
                                    onChange={(e) =>
                                        response.setData('name', e.target.value)
                                    }
                                />
                            </label>
                        )}
                        <label className="grid gap-1.5 text-sm font-medium">
                            Kehadiran
                            <select
                                className="border-input bg-background focus-visible:ring-ring h-11 w-full rounded-md border px-3 focus-visible:ring-2"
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
                                <option value="tidak_hadir">Tidak Hadir</option>
                            </select>
                        </label>
                        <label className="grid gap-1.5 text-sm font-medium">
                            Jumlah orang, termasuk Anda
                            <Input
                                type="number"
                                min={
                                    response.data.attendance_status === 'hadir'
                                        ? 1
                                        : 0
                                }
                                max={
                                    response.data.attendance_status === 'hadir'
                                        ? maxPax
                                        : 0
                                }
                                value={response.data.pax_confirmed}
                                onChange={(e) =>
                                    response.setData(
                                        'pax_confirmed',
                                        Number(e.target.value),
                                    )
                                }
                            />
                        </label>
                        <p role="alert" className="text-destructive text-sm empty:hidden">
                            {Object.values(response.errors).join(' ')}
                        </p>
                        <Button type="submit" disabled={response.processing}>
                            Simpan RSVP
                        </Button>
                    </form>
                )}
        </section>
    );
}
