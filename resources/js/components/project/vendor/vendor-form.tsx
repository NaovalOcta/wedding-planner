import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Form } from "@inertiajs/react";
import { VendorItem, bookingStatus, paymentStatus, vendorCategory } from "@/types/project/vendor";

type VendorFormProps = {
  close: () => void;
  vendor?: VendorItem
}

export default function VendorForm({
  close,
  vendor
}: VendorFormProps) {
  // Used to set the initial value of the form
  const [form, setForm] = useState<
    Omit<
      VendorItem,
      "wedding_vendor_id" | "created_at" | "updated_at"
    >
  >({
    vendor_name: "",
    vendor_category: vendorCategory[0],
    contact_person: "",
    phone_number: "",
    email: "",
    booking_status: bookingStatus[0],
    payment_status: paymentStatus[0],
    agreed_price: 0,
    notes: ""
  });

  /**
   * If task Exist -> Fill the data
   * If task Not Exist -> Set the data to Empty
   */
  useEffect(() => {
    setForm({
      vendor_name: vendor?.vendor_name ?? "",
      vendor_category: vendor?.vendor_category ?? vendorCategory[0],
      contact_person: vendor?.contact_person ?? "",
      phone_number: vendor?.phone_number ?? "",
      email: vendor?.email ?? "",
      booking_status: vendor?.booking_status ?? bookingStatus[0],
      payment_status: vendor?.payment_status ?? paymentStatus[0],
      agreed_price: vendor?.agreed_price ?? 0,
      notes: vendor?.notes ?? "",
    });
  }, [vendor]);

  return (
    <Form className="p-4 space-y-4 h-[calc(100vh-150px)] overflow-y-auto" onSubmit={(e) => e.preventDefault()}>
      {/* Vendor Name */}
      <div>
        <label htmlFor="vendor_name" className="block text-sm font-medium mb-1">
          Vendor Name <span className="text-red-500">*</span>
        </label>
        <Input
          id="vendor_name"
          name="vendor_name"
          type="text"
          value={form.vendor_name}
          onChange={
            (e) => setForm({
              ...form,
              vendor_name: e.target.value
            })
          }
          placeholder="Masukkan nama vendor"
        />
      </div>
      {/* Vendor Category */}
      <div>
        <label htmlFor="vendor_category" className="block text-sm font-medium mb-1">
          Category <span className="text-red-500">*</span>
        </label>
        <Select
          name="vendor_category"
          value={form.vendor_category}
          onValueChange={
            (value) => setForm({
              ...form,
              vendor_category: value as VendorItem["vendor_category"]
            })
          }
        >
          <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
            <SelectValue placeholder="Pilih status" />
          </SelectTrigger>
          <SelectContent className="capitalize">
            {vendorCategory.map((category) => (
              <SelectItem key={category} value={category}>
                {category}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {/* Email */}
      <div>
        <label htmlFor="email" className="block text-sm font-medium mb-1">
          Email
        </label>
        <Input
          id="email"
          name="email"
          type="email"
          value={form.email}
          onChange={
            (e) => setForm({
              ...form,
              email: e.target.value
            })
          }
          placeholder="Masukkan email"
        />
      </div>
      {/* Contact Person */}
      <div>
        <label htmlFor="contact_person" className="block text-sm font-medium mb-1">
          Contact Person
        </label>
        <Input
          id="contact_person"
          name="contact_person"
          type="text"
          value={form.contact_person}
          onChange={
            (e) => setForm({
              ...form,
              contact_person: e.target.value
            })
          }
          placeholder="Masukkan nama contact person"
        />
      </div>
      {/* Phone Number */}
      <div>
        <label htmlFor="phone_number" className="block text-sm font-medium mb-1">
          Phone Number
        </label>
        <Input
          id="phone_number"
          name="phone_number"
          type="text"
          value={form.phone_number}
          onChange={
            (e) => setForm({
              ...form,
              phone_number: e.target.value
            })
          }
          placeholder="Masukkan nomor telepon"
        />
      </div>
      {/* Booking Status */}
      <div>
        <label htmlFor="booking_status" className="block text-sm font-medium mb-1">
          Booking Status
        </label>
        <Select
          name="booking_status"
          value={form.booking_status}
          onValueChange={
            (value) => setForm({
              ...form,
              booking_status: value as VendorItem["booking_status"]
            })
          }
        >
          <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
            <SelectValue placeholder="Pilih status" />
          </SelectTrigger>
          <SelectContent className="capitalize">
            {bookingStatus.map((status) => (
              <SelectItem key={status} value={status}>
                {status}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {/* Payment Status */}
      <div>
        <label htmlFor="payment_status" className="block text-sm font-medium mb-1">
          Payment Status
        </label>
        <Select
          name="payment_status"
          value={form.payment_status}
          onValueChange={
            (value) => setForm({
              ...form,
              payment_status: value as VendorItem["payment_status"]
            })
          }
        >
          <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
            <SelectValue placeholder="Pilih status" />
          </SelectTrigger>
          <SelectContent className="capitalize">
            {paymentStatus.map((status) => (
              <SelectItem key={status} value={status}>
                {status}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {/* Notes */}
      <div>
        <label htmlFor="notes" className="block text-sm font-medium mb-1">
          Notes
        </label>
        <Input
          id="notes"
          name="notes"
          value={form.notes ?? ""}
          onChange={(e) =>
            setForm({
              ...form,
              notes: e.target.value || ""
            })
          }
          placeholder="Masukkan notes untuk vendor yang ingin anda masukkan"
        />
      </div>
      {/* Action buttons */}
      <div className="gap-3 flex flex-col sm:flex-row justify-start pt-2">
        <Button
          variant="outline"
          type="button"
          onClick={close}
          className="hover:text-accent"
        >
          Cancel
        </Button>
        <Button type="submit">Submit</Button>
      </div>
    </Form>
  );
}