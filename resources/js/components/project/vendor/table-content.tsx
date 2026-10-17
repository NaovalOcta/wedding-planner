import { Button } from "@/components/ui/button";
import { SingleTaskTableContentProps, SingleVendorTableContentProps, VendorTableContentProps } from "@/types/project/table-content";
import { usePage } from "@inertiajs/react";
import { Pencil, Trash2Icon } from "lucide-react";
import { Input } from "@/components/ui/input";
import { useDrawerForm } from "@/hooks/use-drawer-form";
import { bookingStatus, paymentStatus, vendorCategory, VendorItem } from "@/types/project/vendor";
import VendorForm from "./vendor-form";
import { Fragment } from "react/jsx-runtime";

export default function VendorTableContent({ vendors, selectedIds, toggleSelect }: VendorTableContentProps) {
  // Check if User is Admin
  const { url } = usePage();
  const isAdmin = url.startsWith("/admin");
  // Used as global state to open drawer for all components
  const { open } = useDrawerForm();

  const handleDelete = (id: number) => {
    if (window.confirm("Apakah kamu yakin ingin menghapus data ini?")) {
      // TODO: Panggil router.delete() Inertia
    }
  };

  // Handle Open Vendor Form with Drawer
  const handleEditVendorForm = (vendor: VendorItem): void => {
    open<VendorItem>({
      title: vendor.vendor_name,
      description: "Silahkan lengkapi data dibawah untuk membuat Vendor baru",
      render: ({ close }) => (
        <VendorForm
          close={close}
          vendor={vendor}
        />
      )
    })
  }

  /**
   * Format Date to Indonesia Date format
   * Example: 09 Jan 2026
   */
  const handleDateFormat = (date: Date) => {
    return date.toLocaleDateString("id-ID", {
      year: "numeric",
      month: "short",
      day: "numeric",
    })
  }

  const tableVendorContent = (
    { vendor, selectedIds, toggleSelect }: SingleVendorTableContentProps
  ) => {
    return (
      <Fragment key={vendor.wedding_vendor_id}>
        <tr
          className={
            `divide-x divide-border text-xs transition-colors hover:bg-muted/30`}
        >
          {/* Empty Checkbox */}
          <td className="w-15 px-5 py-3.5 font-semibold">
            <Input
              type="checkbox"
              className="max-w-4 h-4 accent-primary cursor-pointer"
              checked={selectedIds.includes(Number(vendor.wedding_vendor_id))}
              onChange={() => toggleSelect(Number(vendor.wedding_vendor_id))}
            />
          </td>
          {/* vendor Name */}
          <td className="group max-w-45 truncate whitespace-nowrap px-5 py-4 font-semibold cursor-pointer">
            <div className="gap-5 flex flex-row justify-between items-center">
              <div className="gap-1 flex items-center">
                {/* Title & Amount of Vendor */}
                <div className="flex flex-col item-start">
                  {vendor.vendor_name}
                </div>
              </div>
              <div className="gap-2 flex flex-row">
                {/* Edit Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-accent text-muted-foreground cursor-pointer"
                  onClick={() => handleEditVendorForm(vendor)}
                  title="Edit Vendor"
                >
                  <Pencil className="size-4.5" />
                </Button>
                {/* Delete Button */}
                <Button
                  variant="outline"
                  size="sm"
                  className="invisible group-hover:visible hover:text-red-500 text-muted-foreground cursor-pointer"
                  onClick={() => handleDelete(vendor.wedding_vendor_id)}
                  title="Hapus Vendor"
                >
                  <Trash2Icon className="size-4.5" />
                </Button>
              </div>
            </div>
          </td>

          {/* Vendor Category */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4">
            <div className={`py-0.5 gap-2 flex items-center justify-center text-white bg-accent rounded-sm border border-border shadow-sm capitalize`}>
              {vendor.vendor_category || vendorCategory[0]}
            </div>
          </td>

          {/* Booking Status */}
          <td className="max-w-45 px-5 py-4 capitalize truncate whitespace-nowrap text-muted-foreground">
            {vendor.booking_status || bookingStatus[0]}
          </td>

          {/* Payment Status */}
          <td className="max-w-45 px-5 py-4 capitalize truncate whitespace-nowrap text-muted-foreground">
            {vendor.payment_status || paymentStatus[0]}
          </td>

          {/* Email */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {vendor.email || ""}
          </td>

          {/* Contact Person */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {vendor.contact_person || ""}
          </td>

          {/* Phone Number */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {vendor.phone_number || ""}
          </td>

          {/* Agreed Price */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {(() => {
              const price = vendor.agreed_price || "";
              return price ? new Intl.NumberFormat("id-ID", {
                style: "currency",
                currency: "IDR",
                maximumFractionDigits: 0,
              }).format(price) : "";
            })()}
          </td>

          {/* Notes */}
          <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            {vendor.notes || ""}
          </td>

          {/* Date Created */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {vendor.created_at
                  ? handleDateFormat(vendor.created_at)
                  : handleDateFormat(new Date())}
              </span>
            </div>
          </td>

          {/* Updated At */}
          <td className="whitespace-nowrap px-5 py-4 text-muted-foreground">
            <div className="flex items-center gap-2">
              <i className="fa-regular fa-calendar-days fa-fw text-xs" />
              <span>
                {vendor.updated_at
                  ? handleDateFormat(vendor.updated_at)
                  : handleDateFormat(new Date())}
              </span>
            </div>
          </td>

          {/* Priority */}
          {/* <td className="max-w-45 truncate whitespace-nowrap px-5 py-4 text-muted-foreground">
            <span className={`py-0.5 gap-2 flex items-center justify-start text-foreground capitalize`}>
              {getPriorityColor(vendor.priority || "low")}
              {vendor.priority || '━'}
            </span>
          </td> */}
        </tr>
      </Fragment>
    )
  }

  return (
    <>
      {vendors.length > 0 ? (
        vendors.map((vendor) => {
          return tableVendorContent(
            { vendor, selectedIds, toggleSelect }
          )
        })
      ) : (
        <tr>
          <td
            colSpan={6}
            className="px-5 py-8 text-center text-muted-foreground"
          >
            Tidak ada data Vendor.
          </td>
        </tr>
      )}
    </>
  );
}