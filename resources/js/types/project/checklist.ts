import type { ResourcePermissions } from './checklist-task';

export type ChecklistItem = {
    id: number;
    wedding_id: number;
    title: string;
    description: string;
    created_at: string;
    updated_at: string;
    tasks_count: number;
    completed_tasks_count: number;
    permissions?: ResourcePermissions;
};
