import { WeddingProjectItem } from "@/types/wedding-projects";

export const projectDummyData: WeddingProjectItem[] = [
  {
    id: 0,
    status: "in progress",
    wedding_name: "Ari & Junior",
    wedding_date: "14 Januari 2030",
    wedding_address: {
      venue: "Swiss Grand Hotel Seoul",
      address: "",
      city: "Swiss"
    },
    wedding_guests: 50,
  },
  {
    id: 1,
    status: "completed",
    wedding_name: "Dian & Bagas",
    wedding_date: "20 Desember 2024",
    wedding_address: {
      venue: "The Allure Grand Ballroom",
      address: "",
      city: "Jakarta"
    },
    wedding_guests: 45,
  },
  {
    id: 2,
    status: "canceled",
    wedding_name: "Udin & Titi",
    wedding_date: "20 Desember 2024",
    wedding_address: {
      venue: "The Imaginary Dream",
      address: "",
      city: "Bandung"
    },
    wedding_guests: 20,
  },
];