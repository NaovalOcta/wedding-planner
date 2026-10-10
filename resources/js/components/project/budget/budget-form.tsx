import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Form } from "@inertiajs/react";
import { budgetCategoryEnum, BudgetCategoryEnum, BudgetItem } from "@/types/project/budget";
import { TextArea } from "@/components/ui/input-text-area";

type BudgetFormProps = {
  close: () => void;
  budget?: BudgetItem
}

export default function BudgetForm({
  close,
  budget
}: BudgetFormProps) {
  // Used to set the initial value of the form
  const [form, setForm] = useState<
    Omit<
      BudgetItem,
      "budget_id" | "remaining_amount" | "currency"
    >
  >({
    name: "",
    category: {
      name: undefined
    },
    estimated_amount: 0,
    notes: "",
  });

  /**
   * If task Exist -> Fill the data
   * If task Not Exist -> Set the data to Empty
   */
  useEffect(() => {
    setForm({
      name: budget?.name ?? "",
      notes: budget?.notes ?? "",
      estimated_amount: budget?.estimated_amount ?? 0,
      category: {
        name: budget?.category.name ?? undefined
      }
    });
  }, [budget]);

  /**
   * Handle Numeric Input Reformat
   * Example: 10000 -> 10.000
   */
  const handleNumericFormatChange = (value: string) => {
    const raw = value.replace(/\./g, '');
    const numeric = raw ? Number(raw) : 0;
    return numeric;
  }

  return (
    <Form className="p-4 space-y-4" onSubmit={(e) => e.preventDefault()}>
      {/* Name */}
      <div>
        <label htmlFor="name" className="block text-sm font-medium mb-1">
          Budget Name
        </label>
        <Input
          id="name"
          name="name"
          value={form.name}
          onChange={
            (e) => setForm({
              ...form,
              name: e.target.value
            })
          }
          placeholder="Masukkan nama budget"
        />
      </div>
      {/* Category */}
      <div>
        <label htmlFor="category" className="block text-sm font-medium mb-1">
          Category
        </label>
        <Select
          name="category"
          value={form.category.name}
          onValueChange={
            (value) => setForm({
              ...form,
              category: {
                name: value as BudgetCategoryEnum["name"]
              }
            })
          }
        >
          <SelectTrigger className="w-full hover:border-accent capitalize cursor-pointer">
            <SelectValue placeholder="Pilih kategori" />
          </SelectTrigger>
          <SelectContent className="capitalize">
            {budgetCategoryEnum.map((category) => (
              <SelectItem key={category} value={category}>
                {category}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      {/* Estimated Amount */}
      <div>
        <label htmlFor="estimated_amount" className="block text-sm font-medium mb-1">
          Estimated Amount
        </label>
        <Input
          id="estimated_amount"
          name="estimated_amount"
          type="text"
          min="0"
          step="10000"
          value={form.estimated_amount ? form.estimated_amount.toLocaleString('id-ID') : ''}
          onChange={
            (e) => setForm({
              ...form,
              estimated_amount: handleNumericFormatChange(e.target.value)
            })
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
          onChange={
            (e) => setForm({
              ...form,
              notes: e.target.value
            })
          }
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