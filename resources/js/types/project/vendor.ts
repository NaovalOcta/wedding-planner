export const vendorCategory = [
  "venue",
  "catering",
  "decoration",
  "documentation",
  "make up",
  "attire",
  "entertaintment",
  "souvenir",
  "other",
];

export const bookingStatus = [
  "potential",
  "contacted",
  "negotiation",
  "booked",
  "finished",
  "canceled",
];

export const paymentStatus = [
  "unpaid",
  "paid",
];

export type vendorCategoryEnum = typeof vendorCategory[number] | undefined
export type bookingStatusEnum = typeof bookingStatus[number] | undefined
export type paymentStatusEnum = typeof paymentStatus[number] | undefined

export type VendorItem = {
  wedding_vendor_id: number
  vendor_name: string
  vendor_category: vendorCategoryEnum
  booking_status: bookingStatusEnum
  payment_status: paymentStatusEnum
  email?: string
  contact_person?: string
  phone_number?: string
  agreed_price?: number
  notes?: string
  created_at: Date
  updated_at: Date
}

export type VendorArrayProps = {
  vendors: VendorItem[]
}

export type VendorTableContentProps = {
  vendors: VendorItem[],
  selectedIds: number[],
  toggleSelect: (vendorId: number) => void,
}

export type SingleVendorTableContentProps = {
  vendor: VendorItem,
  selectedIds: number[],
  toggleSelect: (vendorId: number) => void,
}
