import { useMemo } from 'react';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { ArrowUpRight, ListTodo } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { ChecklistItem } from '@/types/project/checklist';

type PlanningProgressCardProps = {
  checklists: ChecklistItem[];
  checklistRouteUrl: string;
}

export default function PlanningProgressCard({
  checklists,
  checklistRouteUrl,
}: PlanningProgressCardProps) {
  /**
   * Get all task that are included in checklist
   */
  const allTasks = useMemo(() => {
    return checklists.flatMap((c) => c.tasks || []);
  }, [checklists]);

  /**
   * Get stats of all tasks (For 1 Checklist)
   */
  const stats = useMemo(() => {
    const total = allTasks.length;
    const completed = allTasks.filter(
      (t) => t.status === 'completed'
    ).length;
    const inProgress = allTasks.filter(
      (t) => t.status === 'in progress'
    ).length;
    const todo = allTasks.filter(
      (t) => t.status === 'todo' || !t.status
    ).length;
    const highPriority = allTasks.filter(
      (t) => t.priority === 'high' && t.status !== 'completed'
    ).length;
    const percentage = total > 0
      ? Math.round((completed / total) * 100)
      : 0;

    return { total, completed, inProgress, todo, highPriority, percentage };
  }, [allTasks]);

  return (
    <Card className="flex flex-col justify-between truncate">
      <div className="space-y-5 ">
        {/* Card Header */}
        <CardHeader className="gap-2 flex flex-col md:flex-row justify-between items-start pb-2">
          {/* Card Title and Description */}
          <div>
            <CardTitle className="text-lg flex flex-wrap items-center gap-2">
              <ListTodo className="size-5 text-primary" />
              Planning Progress
            </CardTitle>
            <CardDescription>Status penyelesaian tugas & checklist persiapan</CardDescription>
          </div>
          {/* Quick Checklist Navigation */}
          <Button variant="ghost" size="sm" asChild>
            <Link href={checklistRouteUrl} className="gap-1 text-xs text-primary">
              Kelola
              <ArrowUpRight className="size-3.5" />
            </Link>
          </Button>
        </CardHeader>

        {/* Card Content */}
        <CardContent className="space-y-5">
          <div className="space-y-2 break-all sm:break-normal">
            {/* Main Progress Bar & Percentage */}
            <div className="space-y-2">
              <div className="gap-2 flex flex-wrap items-center justify-between text-sm">
                <span className="font-medium text-foreground">Total Penyelesaian</span>
                <span className="font-bold text-primary">{stats.percentage}%</span>
              </div>
              <div className="h-2.5 w-full overflow-hidden rounded-full bg-secondary">
                <div
                  className="h-full rounded-full bg-primary transition-all duration-500 ease-in-out"
                  style={{ width: `${stats.percentage}%` }}
                />
              </div>
            </div>
            {/* Statistics Task */}
            <span className="text-sm text-muted-foreground">
              {allTasks.filter((t) => t.status === 'completed').length} / {allTasks.length} Tugas
            </span>
          </div>
        </CardContent>
      </div>
    </Card>
  );
}