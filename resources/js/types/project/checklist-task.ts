export const taskStatusEnum = [
    'todo',
    'in_progress',
    'completed',
    'cancelled',
] as const;
export type ResourcePermissions = { update: boolean; delete: boolean };
export type ResourceSelection = {
    resource: 'Checklist' | 'Task';
    ids: number[];
};
export type WeddingContext = { id: number; wedding_name: string };
export type ChecklistChoice = { id: number; title: string };
export type TaskItem = {
    id: number;
    wedding_id: number;
    checklist_id: number | null;
    title: string;
    description: string | null;
    due_date: string | null;
    status: (typeof taskStatusEnum)[number];
    priority: 'low' | 'medium' | 'high';
    completed_at: string | null;
    created_at: string;
    updated_at: string;
    permissions?: ResourcePermissions;
};
