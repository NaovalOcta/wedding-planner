import { useEffect, useState } from "react";
import { Input } from "@/components/ui/input";
import {
  Select,
  SelectContent,
  SelectItem,
  SelectSeparator,
  SelectTrigger,
  SelectValue,
} from "@/components/ui/select";
import { Form } from "@inertiajs/react";
import { BudgetItem } from "@/types/project/budget";
import { vendorCategory } from "@/types/project/vendor";
import { TextArea } from "@/components/ui/input-text-area";
import { Check, Pencil, Plus, Trash2, X } from "lucide-react";
import { Button } from "@/components/ui/button";

type BudgetFormProps = {
  close: () => void;
  budget?: BudgetItem;
};

const DEFAULT_CATEGORY = "venue";

type FormState = Omit<BudgetItem, "budget_id" | "remaining_amount" | "currency">;

const emptyForm: FormState = {
  name: "",
  category: { name: DEFAULT_CATEGORY },
  estimated_amount: 0,
  notes: "",
};

export default function BudgetForm({ close, budget }: BudgetFormProps) {
  // State for select category open
  const [isSelectOpen, setIsSelectOpen] = useState(false);
  // State for categories (Include custom categories)
  const [categories, setCategories] = useState<string[]>(() => {
    const initialList = [...vendorCategory];
    const current = budget?.category?.name;
    if (current && !initialList.some((c) => c.toLowerCase() === current.toLowerCase())) {
      initialList.push(current);
    }
    return initialList;
  });
  // State for new category input
  const [newCategory, setNewCategory] = useState("");
  // State for edit category input
  const [editCategory, setEditCategory] = useState("");
  // State for edit target
  const [editTarget, setEditTarget] = useState<string | null>(null);
  // State for form
  const [form, setForm] = useState<FormState>(emptyForm);

  /**
   * Fill form on Edit mode / reset on Create mode.
   * Dependency uses budget_id (not an object) to prevent parent re-renders
   * from overwriting the category choice the user just selected.
   */
  useEffect(() => {
    if (budget) {
      const catName = budget.category?.name ?? DEFAULT_CATEGORY;
      setForm({
        name: budget.name ?? "",
        notes: budget.notes ?? "",
        estimated_amount: budget.estimated_amount ?? 0,
        category: {
          name: catName
        },
      });
      setCategories((prev) =>
        prev.some((c) => c.toLowerCase() === catName.toLowerCase())
          ? prev
          : [...prev, catName]
      );
    } else {
      setForm(emptyForm);
    }
  }, [budget?.budget_id]);

  /**
   * Set category name in form
   */
  const setCategoryName = (name: string) =>
    setForm((prev) => ({
      ...prev, category: {
        ...prev.category,
        name
      }
    }));

  /**
   * Check if category is custom
   */
  const isCustomCategory = (value: string) => {
    const trimmed = value.trim().toLowerCase();
    return !!trimmed && !vendorCategory.some((c) => c.toLowerCase() === trimmed);
  };

  /** 
   * Add new category and auto-select and close the dropdown 
   */
  const handleAddNewCategory = () => {
    const rawValue = newCategory.trim();
    if (!rawValue) return;

    const existing = categories.find(
      (cat) => cat.toLowerCase() === rawValue.toLowerCase()
    );
    const categoryToSelect = existing ?? rawValue;

    if (!existing) {
      setCategories((prev) => [...prev, categoryToSelect]);
    }
    setCategoryName(categoryToSelect);
    setNewCategory("");
    setIsSelectOpen(false);
  };

  /**
   * Start edit category and set the edit target and edit category
   */
  const startEditCategory = (oldValue: string) => {
    setEditTarget(oldValue);
    setEditCategory(oldValue);
  };

  /** 
   * Save rename category and auto-select the new name 
   */
  const saveEditedCategory = () => {
    const rawValue = editCategory.trim();
    if (!rawValue || !editTarget) return;

    const target = editTarget.toLowerCase();

    // If the new category name is the same as another existing category, merge them
    const duplicate = categories.find(
      (cat) =>
        cat.toLowerCase() === rawValue.toLowerCase() &&
        cat.toLowerCase() !== target
    );
    const finalName = duplicate ?? rawValue;

    setCategories((prev) => {
      const renamed = prev.map((cat) =>
        cat.toLowerCase() === target
          ? finalName
          : cat
      );
      // remove duplicates (case-insensitive)
      return renamed.filter(
        (cat, i) =>
          renamed.findIndex((c) => c.toLowerCase() === cat.toLowerCase()) === i
      );
    });

    setCategoryName(finalName);
    setEditTarget(null);
    setEditCategory("");
  };

  /**
   * Cancel edit category
   */
  const cancelEdit = () => {
    setEditTarget(null);
    setEditCategory("");
  };

  /** 
   * Delete custom category and fallback to default 
   */
  const deleteCustomCategory = (value: string) => {
    const trimmed = value.trim().toLowerCase();
    if (!trimmed) return;

    setCategories((prev) => prev.filter((cat) => cat.toLowerCase() !== trimmed));
    setForm((prev) =>
      prev.category.name.toLowerCase() === trimmed
        ? {
          ...prev, category: {
            ...prev.category,
            name: DEFAULT_CATEGORY
          }
        }
        : prev
    );
    cancelEdit();
  };

  /**
   * Take only digits, then convert to number
   */
  const parseNumeric = (value: string) => {
    const digits = value.replace(/\D/g, "");
    return digits ? Number(digits) : 0;
  };

  /**
   * Select category
   */
  const selectedCategory =
    categories.find(
      (c) => c.toLowerCase() === form.category.name.toLowerCase()
    ) ?? DEFAULT_CATEGORY;

  return (
    <Form className="p-4 space-y-4" onSubmit={(e) => e.preventDefault()}>
      {/* Budget Name */}
      <div>
        <label htmlFor="name" className="block text-sm font-medium mb-1">
          Budget Name <span className="text-red-500">*</span>
        </label>
        <Input
          id="name"
          name="name"
          value={form.name}
          onChange={(e) => setForm((prev) => ({
            ...prev,
            name: e.target.value
          }))}
          placeholder="Masukkan nama budget"
        />
      </div>

      {/* Select Category */}
      <div>
        <label htmlFor="category" className="block text-sm font-medium mb-1">
          Category <span className="text-red-500">*</span>
        </label>
        <Select
          open={isSelectOpen}
          onOpenChange={setIsSelectOpen}
          name="category"
          value={selectedCategory}
          onValueChange={(value) => {
            if (value) setCategoryName(value);
          }}
        >
          <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
            <SelectValue placeholder="Pilih kategori" />
          </SelectTrigger>
          <SelectContent className="capitalize">
            {categories.map((category) => (
              <SelectItem
                key={category}
                value={category}
                className="cursor-pointer"
              >
                {category}
              </SelectItem>
            ))}

            <SelectSeparator className="my-1.5" />
            <div className="p-1.5">
              <div className="relative flex items-center">
                <Plus className="absolute left-2.5 size-3.5 text-muted-foreground pointer-events-none" />
                <Input
                  type="text"
                  placeholder="Kategori baru..."
                  value={newCategory}
                  onChange={(e) => setNewCategory(e.target.value)}
                  onKeyDown={(e) => {
                    e.stopPropagation();
                    if (e.key === "Enter") {
                      e.preventDefault();
                      handleAddNewCategory();
                    }
                  }}
                  className="pl-8 pr-2 text-xs"
                />
              </div>
              <p className="text-[11px] text-muted-foreground/80 mt-1 px-1">
                Tekan <kbd className="font-semibold text-foreground">Enter</kbd>{" "}
                untuk menambah
              </p>
            </div>
          </SelectContent>
        </Select>

        {/* Edit & Delete kategori custom */}
        <div className="mt-4">
          {isCustomCategory(selectedCategory) && editTarget === null && (
            <div className="gap-2 flex items-center">
              <Button
                type="button"
                size="xs"
                variant="outline"
                title="Edit Kategori"
                className="text-muted-foreground hover:text-orange-400"
                onClick={() => startEditCategory(selectedCategory)}
              >
                <Pencil className="size-4" />
              </Button>
              <Button
                type="button"
                size="xs"
                variant="outline"
                title="Hapus Kategori"
                className="text-muted-foreground hover:text-destructive"
                onClick={() => deleteCustomCategory(selectedCategory)}
              >
                <Trash2 className="size-4" />
              </Button>
            </div>
          )}

          {editTarget !== null && (
            <div className="mt-2 gap-2 flex items-center">
              <Input
                type="text"
                autoFocus
                value={editCategory}
                onChange={(e) => setEditCategory(e.target.value)}
                className="flex-1"
                onKeyDown={(e) => {
                  if (e.key === "Enter") {
                    e.preventDefault();
                    saveEditedCategory();
                  }
                  if (e.key === "Escape") {
                    e.preventDefault();
                    cancelEdit();
                  }
                }}
              />
              <Button
                type="button"
                size="xs"
                variant="outline"
                title="Simpan"
                className="text-muted-foreground hover:text-green-600"
                onClick={saveEditedCategory}
              >
                <Check className="size-4" />
              </Button>
              <Button
                type="button"
                size="xs"
                variant="outline"
                title="Batal"
                className="text-muted-foreground hover:text-orange-400"
                onClick={cancelEdit}
              >
                <X className="size-4" />
              </Button>
            </div>
          )}
        </div>
      </div>

      {/* Estimated Amount */}
      <div>
        <label htmlFor="estimated_amount" className="block text-sm font-medium mb-1">
          Estimated Amount <span className="text-red-500">*</span>
        </label>
        <Input
          id="estimated_amount"
          name="estimated_amount"
          type="text"
          inputMode="numeric"
          value={
            form.estimated_amount
              ? form.estimated_amount.toLocaleString("id-ID")
              : ""
          }
          onChange={(e) =>
            setForm((prev) => ({
              ...prev,
              estimated_amount: parseNumeric(e.target.value),
            }))
          }
          placeholder="Masukkan estimasi jumlah"
        />
      </div>

      {/* Notes */}
      <div>
        <label htmlFor="notes" className="block text-sm font-medium mb-1">
          Notes
        </label>
        <TextArea
          id="notes"
          name="notes"
          value={form.notes}
          onChange={(e) => setForm((prev) => ({ ...prev, notes: e.target.value }))}
          placeholder="Masukkan catatan untuk budget anda"
        />
      </div>

      {/* Action buttons */}
      <div className="gap-3 flex flex-col sm:flex-row justify-start pt-2">
        <Button
          variant="outline"
          type="button"
          onClick={close}
          className="hover:text-accent"
        >
          Cancel
        </Button>
        <Button type="submit">Submit</Button>
      </div>
    </Form>
  );
}