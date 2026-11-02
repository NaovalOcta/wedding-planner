import { TaskItem } from './task';

export type ChecklistItem = {
    checklist_id: number;
    title: string;
    description?: string;
    createdAt?: Date;
    updatedAt?: Date;
    tasks?: TaskItem[];
};

export type ChecklistArrayProps = { checklists: ChecklistRead[] };
export type ChecklistTableProps = {
    checklists: ChecklistRead[];
    selectedIds: string[];
    toggleSelect: (id: string) => void;
    selectedTaskIds: string[];
    toggleTaskSelect: (id: string) => void;
};

export type ChecklistProps = {
    checklist: ChecklistItem;
};
export type ChecklistRead = {
    id: string;
    wedding_id: string;
    title: string;
    description: string;
    created_at: string | null;
    updated_at: string | null;
    tasks_count: number;
    completed_tasks_count: number;
    summary: {
        status: import('./task').TaskStatus;
        todo_count: number;
        in_progress_count: number;
        completed_count: number;
        cancelled_count: number;
        active_priority: import('./task').TaskPriority | null;
        active_due_date: string | null;
        priority_matches: Record<import('./task').TaskPriority, boolean>;
        has_overdue: boolean;
    };
    permissions: { update: boolean; delete: boolean };
    urls: { show: string; update: string; destroy: string };
};
