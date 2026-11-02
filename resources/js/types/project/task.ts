export const taskStatus = ['todo', 'in progress', 'completed', 'canceled'];

export const taskPriority = ['low', 'medium', 'high'];

export type taskStatusEnum = (typeof taskStatus)[number];
export type taskPriorityEnum = (typeof taskPriority)[number];

export type TaskItem = {
    task_id: number;
    checklist_id: number;
    title: string;
    description?: string | null;
    due_date?: Date;
    status?: taskStatusEnum;
    priority?: taskPriorityEnum;
    completed_at?: Date;
    created_at: Date;
    updated_at: Date;
};
export const taskStatuses = [
    'todo',
    'in_progress',
    'completed',
    'cancelled',
] as const;
export const taskPriorities = ['low', 'medium', 'high'] as const;
export type TaskStatus = (typeof taskStatuses)[number];
export type TaskPriority = (typeof taskPriorities)[number];
export type TaskRead = {
    id: string;
    wedding_id: string;
    checklist_id: string | null;
    title: string;
    description: string | null;
    status: TaskStatus;
    priority: TaskPriority;
    due_date: string;
    completed_at: string | null;
    created_at: string | null;
    updated_at: string | null;
    permissions: { update: boolean; delete: boolean };
    urls: { update: string; destroy: string };
};
