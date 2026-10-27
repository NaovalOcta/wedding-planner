import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Form } from "@inertiajs/react";
import { rsvpAttendanceStatus, RsvpExcludeForm, RsvpItem } from "@/types/project/rsvp";
import { GuestExcludeForm, GuestItem, guestRelationship, guestRelationshipEnum } from "@/types/project/guest";
import { guestDummy } from "@/dummy_data/guest";

type RsvpFormProps = {
  close: () => void;
  rsvp?: RsvpItem
}

export default function RsvpForm({
  close,
  rsvp
}: RsvpFormProps) {
  // Used to set the initial value of the form
  const [form, setForm] = useState<
    Omit<
      RsvpItem,
      RsvpExcludeForm["excludeList"] | "pax_confirmed"
    > &
    Omit<
      GuestItem,
      GuestExcludeForm["excludeList"]
    >
  >({
    name: "",
    attendance_status: "pending",
    relationship: "family",
    guest_contact: {
      email: "",
      phone_number: ""
    },
    notes: "",
  });

  /**
   * If task Exist -> Fill the data
   * If task Not Exist -> Set the data to Empty
   */
  useEffect(() => {
    setForm({
      name: guestDummy[rsvp!.guest_id].name ?? "",
      attendance_status: rsvp?.attendance_status ?? "pending",
      relationship: guestDummy[rsvp!.guest_id].relationship ?? "family",
      guest_contact: {
        email: guestDummy[rsvp!.guest_id].guest_contact.email ?? "",
        phone_number: guestDummy[rsvp!.guest_id].guest_contact.phone_number ?? ""
      },
      notes: guestDummy[rsvp!.guest_id].notes ?? "",
    });
  }, [rsvp]);

  return (
    <Form className="p-4 space-y-4 h-[calc(100vh-150px)] overflow-y-auto" onSubmit={(e) => e.preventDefault()}>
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
            {rsvpAttendanceStatus.map((status) => (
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
          placeholder="Masukkan notes untuk guest yang ingin anda masukkan"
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