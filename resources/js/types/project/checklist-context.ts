import type { ChecklistRead } from './checklist';
import type { TaskRead } from './task';
export type PageContext =
    | { kind: 'checklists.index' }
    | { kind: 'checklists.show'; resource_id: string }
    | { kind: 'tasks.index' };
export type ChecklistTaskPage = {
    wedding: { id: string };
    page_context: PageContext;
    business_date: string;
    business_timezone: 'Asia/Jakarta';
    checklists: ChecklistRead[];
    tasks?: TaskRead[];
    permissions: {
        createChecklist: boolean;
        createTask: boolean;
        bulkDeleteChecklists: boolean;
        bulkDeleteTasks: boolean;
    };
    urls: {
        recovery: string;
        checklistsIndex: string;
        tasksIndex: string;
        storeChecklist: string;
        storeTask: string;
        bulkDeleteChecklists: string;
        bulkDeleteTasks: string;
    };
};
export type ResourceKind = 'checklist' | 'task';
export function pageScope(page: ChecklistTaskPage): string {
    return `${page.wedding.id}:${page.page_context.kind}:${page.page_context.kind === 'checklists.show' ? page.page_context.resource_id : ''}`;
}
export function mutationOrigin(page: ChecklistTaskPage): string {
    return page.page_context.kind === 'checklists.show'
        ? `checklists.show:${page.page_context.resource_id}`
        : page.page_context.kind;
}
