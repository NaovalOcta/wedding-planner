import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { TextArea } from "@/components/ui/input-text-area";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { GuestExcludeForm, GuestItem, guestRelationship } from "@/types/project/guest";
import { rsvpAttendanceStatus, RsvpExcludeForm, RsvpItem } from "@/types/project/rsvp";
import { Form } from "@inertiajs/react";
import { useState } from "react";

export default function RsvpSelfRegistration() {
  // Used to set the initial value of the form
  const [form, setForm] = useState<
    Omit<
      RsvpItem,
      RsvpExcludeForm["excludeList"]
    > &
    Omit<
      GuestItem,
      GuestExcludeForm["excludeList"]
    >
  >({
    name: "",
    attendance_status: "confirmed",
    relationship: "family",
    pax_confirmed: 1,
    guest_contact: {
      email: "",
      phone_number: ""
    },
    notes: "",
  });

  return (
    <div className="w-full max-w-lg m-auto p-7 space-y-10 rounded-lg border border-border bg-white break-all sm:break-normal">
      <h1 className="font-semibold text-xl text-center">
        Guest Registration Form
      </h1>
      <Form
        className="space-y-4 h-[calc(100vh-150px)] overflow-y-auto"
        onSubmit={(e) => e.preventDefault()}
      >
        {/* Name */}
        <div>
          <label htmlFor="name" className="block text-sm font-medium mb-1">
            Guest Name <span className="text-red-500">*</span>
          </label>
          <Input
            id="name"
            name="name"
            type="text"
            value={form.name}
            onChange={
              (e) => setForm({
                ...form,
                name: e.target.value
              })
            }
            placeholder="Masukkan nama tamu"
            required
          />
        </div>
        <div className="gap-3 grid grid-cols-1 sm:grid-cols-2 items-center">
          {/* Attendance Status */}
          <div>
            <label htmlFor="attendance_status" className="block text-sm font-medium mb-1">
              Attendance Status <span className="text-red-500">*</span>
            </label>
            <Select
              name="attendance_status"
              value={form.attendance_status}
              onValueChange={
                (value) => setForm({
                  ...form,
                  attendance_status: value as RsvpItem["attendance_status"]
                })
              }
              required
            >
              <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
                <SelectValue placeholder="Pilih status" />
              </SelectTrigger>
              <SelectContent className="capitalize">
                {rsvpAttendanceStatus.filter((status) => status !== "pending").map((status) => (
                  <SelectItem key={status} value={status}>
                    {status}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
          {/* Relationship */}
          <div>
            <label htmlFor="relationship" className="block text-sm font-medium mb-1">
              Relationship <span className="text-red-500">*</span>
            </label>
            <Select
              name="relationship"
              value={form.relationship}
              onValueChange={
                (value) => setForm({
                  ...form,
                  relationship: value as GuestItem["relationship"]
                })
              }
              required
            >
              <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
                <SelectValue placeholder="Pilih status" />
              </SelectTrigger>
              <SelectContent className="capitalize">
                {guestRelationship.map((relationship) => (
                  <SelectItem key={relationship} value={relationship}>
                    {relationship}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          </div>
        </div>
        {/* Pax Confirmed */}
        <div>
          <label htmlFor="pax_confirmed" className="block text-sm font-medium mb-1">
            Pax Confirmed <span className="text-red-500">*</span>
          </label>
          <Input
            id="pax_confirmed"
            name="pax_confirmed"
            type="number"
            min="1"
            value={form.pax_confirmed}
            onChange={
              (e) => setForm({
                ...form,
                pax_confirmed: Number(e.target.value)
              })
            }
            placeholder="Masukkan jumlah tamu yang akan hadir"
            required
          />
        </div>
        <div className="gap-3 grid grid-cols-1 sm:grid-cols-2 items-center">
          {/* Email */}
          <div>
            <label htmlFor="email" className="block text-sm font-medium mb-1">
              Email
            </label>
            <Input
              id="email"
              name="email"
              type="email"
              value={form.guest_contact.email}
              onChange={
                (e) => setForm({
                  ...form,
                  guest_contact: {
                    ...form.guest_contact,
                    email: e.target.value
                  }
                })
              }
              placeholder="Masukkan email"
            />
          </div>
          {/* Phone Number */}
          <div>
            <label htmlFor="phone_number" className="block text-sm font-medium mb-1">
              Phone Number <span className="text-red-500">*</span>
            </label>
            <Input
              id="phone_number"
              name="phone_number"
              type="text"
              value={form.guest_contact.phone_number}
              onChange={
                (e) => setForm({
                  ...form,
                  guest_contact: {
                    ...form.guest_contact,
                    phone_number: e.target.value
                  }
                })
              }
              placeholder="Masukkan nomor telepon"
            />
          </div>
        </div>
        {/* Notes */}
        <div>
          <label htmlFor="notes" className="block text-sm font-medium mb-1">
            Notes
          </label>
          <TextArea
            id="notes"
            name="notes"
            value={form.notes ?? ""}
            maxLength={250}
            onChange={(e) =>
              setForm({
                ...form,
                notes: e.target.value || ""
              })
            }
            placeholder="Masukkan notes untuk guest yang ingin anda masukkan"
            className="resize-none"
          ></TextArea>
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
    </div>
  );
}