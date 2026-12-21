import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import VendorTableContent from './table-content';
import { Input } from '@/components/ui/input';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import type {
    WeddingVendorDTO,
    WeddingVendorIndexProps,
} from '@/types/project/vendor';
import { router, usePage } from '@inertiajs/react';
import { vendorSelection, vendorQuery } from '@/lib/wedding-vendor';
import { usePlanningCycleVersion } from '@/lib/planning-cycle';
import {
    destroy,
    bulkDestroy,
} from '@/actions/App/Http/Controllers/WeddingVendorController';
import { toast } from 'sonner';

export default function VendorTable({
    vendors,
}: {
    vendors: WeddingVendorDTO[];
}) {
    // State to save Vendor ID
    const [selectedIds, setSelectedIds] = useState<string[]>([]);
    const { props } = usePage<WeddingVendorIndexProps>();
    const expectedCycle = usePlanningCycleVersion();
    const key = JSON.stringify([
        props.weddingId,
        props.filters,
        vendors.map((row) => [row.id, row.permissions.delete]),
    ]);
    const [dataset, setDataset] = useState(key);
    if (dataset !== key) {
        setDataset(key);
        setSelectedIds([]);
    }
    const allVendorIds = vendors
        .filter((vendor) => vendor.permissions.delete)
        .map((vendor) => vendor.id);
    // Total Vendor count
    const totalVendorCount = allVendorIds.length;
    // Check if all Vendor is checked
    const allChecked =
        totalVendorCount > 0 && selectedIds.length === totalVendorCount;
    // Toggle Select Function (One by One)
    const toggleSelect = (id: string) => {
        setSelectedIds((prev) =>
            prev.includes(id)
                ? prev.filter((i) => i !== id)
                : vendorSelection(prev, [...prev, id]),
        );
    };
    // Select All / Deselect All Function
    const handleSelectAll = (checked: boolean) => {
        setSelectedIds(
            checked ? vendorSelection(selectedIds, allVendorIds) : [],
        );
    };

    const [pending, setPending] = useState(false);
    const [ambiguous, setAmbiguous] = useState(false);
    const [error, setError] = useState('');
    const pendingRef = useRef(false);
    const cancel = useRef<(() => void) | null>(null);
    const alive = useRef(true);
    const current = useRef(props);
    current.current = props;
    useEffect(() => {
        alive.current = true;
        return () => {
            alive.current = false;
            cancel.current?.();
        };
    }, []);
    const mutate = (ids: string[], single = false) => {
        const eligible = props.vendors.data
            .filter((row) => row.permissions.delete)
            .map((row) => row.id);
        if (
            !ids.length ||
            pendingRef.current ||
            ambiguous ||
            ids.some((id) => !eligible.includes(id))
        )
            return;
        const deletionFingerprints: Record<string, string> = {};
        const hasMissingFingerprint = ids.some((id) => {
            const fingerprint = current.current.vendors.data.find(
                (row) => row.id === id,
            )?.deletion_fingerprint;
            if (
                typeof fingerprint !== 'string' ||
                !/^[a-f0-9]{64}$/.test(fingerprint)
            ) {
                return true;
            }

            deletionFingerprints[id] = fingerprint;
            return false;
        });
        if (hasMissingFingerprint) {
            setError(
                'Data konfirmasi Vendor tidak tersedia. Muat ulang daftar sebelum menghapus.',
            );
            return;
        }
        const message = single
            ? 'Menghapus Vendor ini'
            : `Menghapus ${ids.length} Vendor terpilih`;
        if (
            !window.confirm(
                `${message} akan mengubah kewajiban otomatis yang masih ada menjadi Historical dan melepas hubungan Vendor pada Expense manual. Name, snapshot, nilai, tanggal, dan pembayaran tetap dipertahankan; kewajiban finansial tidak diselesaikan atau dihapus. Appointment terkait juga akan dihapus. Seluruh pilihan dihapus atau tidak ada perubahan. Lanjutkan?`,
            )
        )
            return;
        const wedding = props.weddingId;
        const singleRow = single
            ? current.current.vendors.data.find((row) => row.id === ids[0])
            : undefined;
        const termination =
            singleRow?.obligation.eligible &&
            typeof singleRow.obligation.fingerprint === 'string' &&
            window.confirm(
                'Kewajiban otomatis ini tercatat belum dibayar (0). OK: selesaikan kewajiban dengan bukti durable. Batal: simpan sebagai Historical lalu hapus Vendor.',
            )
                ? {
                      terminate_obligation: true,
                      obligation_fingerprint:
                          singleRow.obligation.fingerprint,
                      idempotency_key: crypto.randomUUID(),
                  }
                : {};
        const valid = () =>
            alive.current && current.current.weddingId === wedding;
        pendingRef.current = true;
        setPending(true);
        setError('');
        const uncertain = () => {
            if (valid()) {
                setAmbiguous(true);
                setError(
                    'Hasil penghapusan belum dapat dipastikan. Muat ulang daftar dan periksa hasil sebelum tindakan berikutnya.',
                );
            }
            return false;
        };
        router.visit(
            single
                ? withStringRouteIds(destroy.url)({ wedding, weddingVendor: ids[0] })
                : withStringRouteIds(bulkDestroy.url)({ wedding }),
            {
                method: 'delete',
                data: single
                    ? {
                          confirmed: true,
                          deletion_fingerprint:
                              deletionFingerprints[ids[0]],
                          expected_cycle: expectedCycle,
                          ...termination,
                      }
                    : {
                          ids,
                          deletion_fingerprints: deletionFingerprints,
                          confirmed: true,
                          expected_cycle: expectedCycle,
                      },
                headers: { 'X-WV-Index-Query': vendorQuery(props.filters) },
                replace: true,
                preserveState: true,
                preserveScroll: true,
                onCancelToken: (token) => {
                    cancel.current = () => token.cancel();
                },
                onSuccess: () => {
                    if (valid()) {
                        setSelectedIds([]);
                        toast.success('Vendor berhasil dihapus.');
                    }
                },
                onError: (errors) => {
                    if (valid()) {
                        setError(Object.values(errors).join(' '));
                        setSelectedIds((previous) =>
                            previous.filter((id) =>
                                current.current.vendors.data.some(
                                    (row) =>
                                        row.id === id && row.permissions.delete,
                                ),
                            ),
                        );
                    }
                },
                onNetworkError: uncertain,
                onHttpException: uncertain,
                onCancel: uncertain,
                onFinish: () => {
                    pendingRef.current = false;
                    if (valid()) setPending(false);
                },
            },
        );
    };
    const handleBulkDelete = () => mutate(selectedIds);

    return (
        <>
            {error && (
                <p role="alert" className="text-sm text-red-500">
                    {error}
                </p>
            )}
            {ambiguous && (
                <Button
                    variant="outline"
                    onClick={() => window.location.reload()}
                >
                    Muat ulang daftar
                </Button>
            )}
            {/* Toolbar */}
            <div
                className={`fixed inset-x-0 -bottom-2 z-50 flex justify-center transition-transform duration-300 ${selectedIds.length > 0 ? 'translate-y-0' : 'translate-y-full'}`}
            >
                {/* Selected Item Delete Button (Bulk Delete Button) */}
                <div
                    className={`bg-primary border-border flex w-auto items-center justify-center gap-3 rounded-md border-2 p-2 ${selectedIds.length > 0 ? '' : 'invisible'}`}
                >
                    {/* Delete Vendor - Button */}
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={pending || ambiguous}
                        onClick={handleBulkDelete}
                    >
                        <span>
                            <i className="fa-solid fa-trash mr-2"></i>
                            Delete {selectedIds.length} item
                        </span>
                    </Button>
                    {/* Select All Vendor - Button */}
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={
                            pending ||
                            ambiguous ||
                            (!allChecked && allVendorIds.length > 50)
                        }
                        onClick={() => handleSelectAll(!allChecked)}
                    >
                        {allChecked ? (
                            <span>
                                <i className="fa-solid fa-square mr-2"></i>
                                Deselect All
                            </span>
                        ) : (
                            <span>
                                <i className="fa-solid fa-square-check mr-2"></i>
                                Select All
                            </span>
                        )}
                    </Button>
                </div>
            </div>
            <div className="border-border bg-card dark:border-sidebar-border w-full overflow-hidden rounded-md border-2 shadow-sm">
                <div className="overflow-x-auto">
                    {/* Main Table */}
                    <table className="text-foreground w-full table-auto text-left text-sm">
                        {/* Header Tabel */}
                        <thead className="border-border bg-muted/50 text-muted-foreground border-b text-xs uppercase">
                            <tr className="divide-border divide-x">
                                {/* Empty Checkbox */}
                                <th className="w-15 px-5 py-3.5 font-semibold">
                                    <Input
                                        type="checkbox"
                                        className="accent-primary h-4 max-w-4 cursor-pointer"
                                        aria-label="Select all Vendors"
                                        title={
                                            allVendorIds.length > 50
                                                ? 'Maksimal 50 Vendor. Pilih satu per satu.'
                                                : 'Select All'
                                        }
                                        disabled={
                                            pending ||
                                            ambiguous ||
                                            allVendorIds.length === 0 ||
                                            allVendorIds.length > 50
                                        }
                                        checked={allChecked}
                                        onChange={(e) =>
                                            handleSelectAll(e.target.checked)
                                        }
                                    />
                                </th>

                                {/* Vendor Name */}
                                <th className="p-0 font-semibold">
                                    <div className="w-80 min-w-80 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Vendor Name
                                    </div>
                                </th>

                                {/* Vendor Category */}
                                <th className="p-0 font-semibold">
                                    <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Vendor Category
                                    </div>
                                </th>

                                {/* Booking Status */}
                                <th className="p-0 font-semibold">
                                    <div className="w-40 min-w-30 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Booking Status
                                    </div>
                                </th>

                                {/* Priority */}
                                <th className="p-0 font-semibold">
                                    <div className="w-45 min-w-30 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Priority
                                    </div>
                                </th>

                                {/* Email */}
                                <th className="p-0 font-semibold">
                                    <div className="w-45 min-w-30 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Email
                                    </div>
                                </th>

                                {/* Contact Person */}
                                <th className="p-0 font-semibold">
                                    <div className="w-45 min-w-30 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Contact Person
                                    </div>
                                </th>

                                {/* Phone Number */}
                                <th className="p-0 font-semibold">
                                    <div className="w-45 min-w-30 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Phone Number
                                    </div>
                                </th>

                                {/* Agreed Price */}
                                <th className="p-0 font-semibold">
                                    <div className="w-45 min-w-30 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Agreed Price
                                    </div>
                                </th>

                                {/* Notes */}
                                <th className="p-0 font-semibold">
                                    <div className="w-45 min-w-30 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Notes
                                    </div>
                                </th>

                                {/* Date Created */}
                                <th className="p-0 font-semibold">
                                    <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Created Date
                                    </div>
                                </th>

                                {/* Updated Date */}
                                <th className="p-0 font-semibold">
                                    <div className="w-40 min-w-40 resize-x overflow-auto px-5 py-3.5 [&::-webkit-resizer]:hidden">
                                        Updated Date
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-border divide-x divide-y">
                            <VendorTableContent
                                vendors={vendors || []}
                                selectedIds={selectedIds}
                                toggleSelect={toggleSelect}
                                pending={pending || ambiguous}
                                onDelete={(vendor) => mutate([vendor.id], true)}
                            />
                        </tbody>
                    </table>
                </div>
            </div>
        </>
    );
}
