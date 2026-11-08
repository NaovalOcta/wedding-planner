import { Button } from '@/components/ui/button';
import {
    SingleVendorTableContentProps,
    VendorTableContentProps,
} from '@/types/project/table-content';
import { usePage } from '@inertiajs/react';
import { Pencil, Trash2Icon } from 'lucide-react';
import { Input } from '@/components/ui/input';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import type {
    WeddingVendorDTO,
    WeddingVendorIndexProps,
} from '@/types/project/vendor';
import {
    vendorMoney,
    vendorDate,
    vendorBookingLabels,
    vendorPriorityLabels,
} from '@/lib/wedding-vendor';
import VendorForm from './vendor-form';
import { Fragment } from 'react/jsx-runtime';

export default function VendorTableContent({
    vendors,
    selectedIds,
    toggleSelect,
    onDelete,
    pending,
}: VendorTableContentProps & {
    onDelete: (vendor: WeddingVendorDTO) => void;
    pending: boolean;
}) {
    const { props } = usePage<WeddingVendorIndexProps>();
    const { open } = useDrawerForm();
    const handleEditVendorForm = (vendor: WeddingVendorDTO) => {
        if (!vendor.permissions.update || pending) return;
        open({
            title: vendor.vendor_name,
            guarded: true,
            scopeKey: props.weddingId,
            description:
                'Silahkan isi dan ubah data dibawah ini untuk mengubah data Vendor',
            render: (controls) => <VendorForm {...controls} vendor={vendor} />,
        });
    };
    const tableVendorContent = ({
        vendor,
        selectedIds,
        toggleSelect,
    }: SingleVendorTableContentProps) => {
        return (
            <Fragment key={vendor.id}>
                <tr
                    className={`divide-border hover:bg-muted/30 divide-x text-xs transition-colors`}
                >
                    {/* Empty Checkbox */}
                    <td className="w-15 px-5 py-3.5 font-semibold">
                        <Input
                            type="checkbox"
                            className="accent-primary h-4 max-w-4 cursor-pointer"
                            disabled={
                                !vendor.permissions.delete ||
                                pending ||
                                (!selectedIds.includes(vendor.id) &&
                                    selectedIds.length >= 50)
                            }
                            checked={selectedIds.includes(vendor.id)}
                            onChange={() => toggleSelect(vendor.id)}
                        />
                    </td>
                    {/* vendor Name */}
                    <td className="group max-w-45 cursor-pointer truncate px-5 py-4 font-semibold whitespace-nowrap">
                        <div className="flex flex-row items-center justify-between gap-5">
                            <div className="item-start flex flex-col truncate">
                                {vendor.vendor_name}
                            </div>
                            <div className="flex flex-row gap-2">
                                {/* Edit Button */}
                                {vendor.permissions.update && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="hover:text-accent text-muted-foreground invisible cursor-pointer group-hover:visible"
                                        onClick={() =>
                                            handleEditVendorForm(vendor)
                                        }
                                        disabled={pending}
                                        title="Edit Vendor"
                                    >
                                        <Pencil className="size-4.5" />
                                    </Button>
                                )}
                                {/* Delete Button */}
                                {vendor.permissions.delete && (
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="text-muted-foreground invisible cursor-pointer group-hover:visible hover:text-red-500"
                                        onClick={() => onDelete(vendor)}
                                        disabled={pending}
                                        title="Hapus Vendor"
                                    >
                                        <Trash2Icon className="size-4.5" />
                                    </Button>
                                )}
                            </div>
                        </div>
                    </td>

                    {/* Vendor Category */}
                    <td className="max-w-45 truncate px-5 py-4 whitespace-nowrap">
                        <div
                            className={`bg-accent border-border flex items-center justify-center gap-2 rounded-sm border py-0.5 text-white capitalize shadow-sm`}
                        >
                            {vendor.budget_category.name}
                        </div>
                    </td>

                    {/* Booking Status */}
                    <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap capitalize">
                        {vendorBookingLabels[vendor.booking_status]}
                    </td>

                    {/* Priority */}
                    <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap capitalize">
                        {vendorPriorityLabels[vendor.priority]}
                    </td>

                    {/* Email */}
                    <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                        {vendor.email || ''}
                    </td>

                    {/* Contact Person */}
                    <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                        {vendor.contact_person || ''}
                    </td>

                    {/* Phone Number */}
                    <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                        {vendor.phone_number || ''}
                    </td>

                    {/* Agreed Price */}
                    <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                        {vendorMoney(vendor.agreed_price)}
                    </td>

                    {/* Notes */}
                    <td className="text-muted-foreground max-w-45 truncate px-5 py-4 whitespace-nowrap">
                        {vendor.notes || ''}
                    </td>

                    {/* Date Created */}
                    <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                        <div className="flex items-center gap-2">
                            <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                            <span>{vendorDate(vendor.created_at)}</span>
                        </div>
                    </td>

                    {/* Updated At */}
                    <td className="text-muted-foreground px-5 py-4 whitespace-nowrap">
                        <div className="flex items-center gap-2">
                            <i className="fa-regular fa-calendar-days fa-fw text-xs" />
                            <span>{vendorDate(vendor.updated_at)}</span>
                        </div>
                    </td>
                </tr>
            </Fragment>
        );
    };

    return (
        <>
            {vendors.length > 0 ? (
                vendors.map((vendor) => {
                    return tableVendorContent({
                        vendor,
                        selectedIds,
                        toggleSelect,
                    });
                })
            ) : (
                <tr>
                    <td
                        colSpan={12}
                        className="text-muted-foreground px-5 py-8 text-center"
                    >
                        Tidak ada data Vendor.
                    </td>
                </tr>
            )}
        </>
    );
}
