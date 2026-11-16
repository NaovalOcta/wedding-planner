import { BudgetItem } from "@/types/project/budget";
import { ChecklistItem } from "@/types/project/checklist";
import { EventItem } from "@/types/project/event";
import { GuestItem } from "@/types/project/guest";
import { RsvpItem } from "@/types/project/rsvp";
import { WeddingProjectItem } from "@/types/wedding-projects";

export type DashboardProps = {
  role?: string;
  id?: string | number;
  project?: WeddingProjectItem;
  checklists?: ChecklistItem[];
  budgets?: BudgetItem[];
  events?: EventItem[];
  guests?: GuestItem[];
  rsvps?: RsvpItem[];
}