import { ChecklistProps } from "@/types/project/checklist";
import TaskTableContent from "./table-content";
import { Input } from "@/components/ui/input";
import { useState } from "react";
import { Button } from "@/components/ui/button";

export default function TaskTable({ checklist }: ChecklistProps) {
  // State to save task ID
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  // Get all task ID
  const allTaskIds = (checklist.tasks ?? []).map((t) => Number(t.task_id));
  // Total task count
  const totalTaskCount = allTaskIds.length;
  const allChecked = totalTaskCount > 0 && selectedIds.length === totalTaskCount;
  // Toggle Select Function (One by One)
  const toggleSelect = (id: number) => {
    setSelectedIds((prev) =>
      prev.includes(id) ? prev.filter((i) => i !== id) : [...prev, id]
    );
  };
  // Select All / Deselect All Function
  const handleSelectAll = (checked: boolean) => {
    setSelectedIds(checked ? allTaskIds : []);
  };

  // Handle Bulk Delete
  const handleBulkDelete = async () => {
    if (selectedIds.length === 0) return;
    if (!window.confirm(`Hapus ${selectedIds.length} task terpilih?`)) return;

    /**
     * TODO: Add Delete Routing / API Call
     */
  };

  return (
    <>
      {/* Toolbar */}
      <div className={`fixed inset-x-0 -bottom-2 flex justify-center z-50 transition-transform duration-300 ${selectedIds.length > 0 ? 'translate-y-0' : 'translate-y-full'}`}>
        {/* Selected Item Delete Button (Bulk Delete Button) */}
        <div className={`w-auto p-2 gap-3 flex items-center justify-center bg-primary rounded-md border-2 border-border ${selectedIds.length > 0 ? "" : "invisible"}`}>
          {/* Delete Task - Button */}
          <Button
            variant="outline"
            size="sm"
            onClick={handleBulkDelete}
            asChild
          >
            <div>
              <i className="fa-solid fa-trash mr-2"></i>
              Hapus {selectedIds.length} item
            </div>
          </Button>
          {/* Select All Task - Button */}
          <Button
            variant="outline"
            size="sm"
            onClick={() => handleSelectAll(true)}
            asChild
          >
            <div>
              <i className="fa-solid fa-check mr-2"></i>
              Pilih Semua
            </div>
          </Button>
        </div>
      </div>
      {/* Header
      <div className={`w-full gap-5 flex flex-col items-start`}>
        <Link
          href={project_checklist()}
          className="gap-5 flex items-center justify-start rounded-lg text-muted-foreground hover:text-accent"
        >
          <i className="fa-solid fa-arrow-left" />
          <span>
            Checklist Management
          </span>
        </Link>
      </div> */}
      <div className="w-full overflow-hidden rounded-md border-2 border-border bg-card shadow-sm dark:border-sidebar-border">
        <div className="overflow-x-auto">
          {/* Main Table */}
          <table className="w-full table-auto text-left text-sm text-foreground">
            {/* Header Tabel */}
            <thead className="border-b border-border bg-muted/50 text-xs uppercase text-muted-foreground">
              <tr className="divide-x divide-border">
                <th className="w-15 px-5 py-3.5 font-semibold">
                  <Input
                    type="checkbox"
                    className="max-w-4 h-4 accent-primary cursor-pointer"
                    checked={allChecked}
                    onChange={e => handleSelectAll(e.target.checked)}
                  />
                </th>

                {/* Bungkus teks dengan <div> yang memiliki resize-x */}
                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-100 w-80 px-5 py-3.5">
                    Judul
                  </div>
                </th>

                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-80 px-5 py-3.5">
                    Deskripsi
                  </div>
                </th>

                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-32 w-45 px-5 py-3.5">
                    Status
                  </div>
                </th>

                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-32 w-45 px-5 py-3.5">
                    Prioritas
                  </div>
                </th>

                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-36 w-45 px-5 py-3.5">
                    Tanggal Dibuat
                  </div>
                </th>

                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-36 w-45 px-5 py-3.5">
                    Tenggat Waktu
                  </div>
                </th>

                <th className="p-0 font-semibold">
                  <div className="[&::-webkit-resizer]:hidden resize-x overflow-auto min-w-40 w-45 px-5 py-3.5">
                    Tanggal Selesai
                  </div>
                </th>
              </tr>
            </thead>
            <tbody className="divide-x divide-y divide-border">
              <TaskTableContent
                checklist={checklist}
                selectedIds={selectedIds}
                toggleSelect={toggleSelect}
                tasks={checklist.tasks || []}
                isExpanded={false}
              />
            </tbody>
          </table>
        </div>
      </div>
    </>
  );
}