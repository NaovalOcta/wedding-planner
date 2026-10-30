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
    summary: {
        status: 'todo' | 'in_progress' | 'completed' | 'cancelled';
        todo_count: number;
        in_progress_count: number;
        completed_count: number;
        cancelled_count: number;
        active_priority: 'low' | 'medium' | 'high' | null;
        active_due_date: string | null;
        priority_matches: { low: boolean; medium: boolean; high: boolean };
        has_overdue: boolean;
    };
    permissions?: ResourcePermissions;
};
