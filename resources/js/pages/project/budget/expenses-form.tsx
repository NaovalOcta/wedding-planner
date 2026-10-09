import { useEffect, useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Form } from "@inertiajs/react";
import { BudgetExpenseItem } from "@/types/project/budget";
import { TextArea } from "@/components/ui/input-text-area";

type BudgetExpensesFormProps = {
  close: () => void;
  expense?: BudgetExpenseItem
}

export default function ExpensesForm({
  close,
  expense
}: BudgetExpensesFormProps) {
  // Used to set the initial value of the form
  const [form, setForm] = useState<
    Omit<
      BudgetExpenseItem,
      "expense_id" | "budget_id" | "payment_status"
    >
  >({
    vendor_name: "",
    description: "",
    amount: 0,
    expense_date: new Date(),
  });

  /**
   * If task Exist -> Fill the data
   * If task Not Exist -> Set the data to Empty
   */
  useEffect(() => {
    setForm({
      vendor_name: expense?.vendor_name ?? "",
      description: expense?.description ?? "",
      amount: expense?.amount ?? 0,
      expense_date: expense?.expense_date ?? new Date(),
    });
  }, [expense]);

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
        <label htmlFor="vendor_name" className="block text-sm font-medium mb-1">
          Nama Vendor
        </label>
        <Input
          id="vendor_name"
          name="vendor_name"
          value={form.vendor_name}
          onChange={
            (e) => setForm({
              ...form,
              vendor_name: e.target.value
            })
          }
          placeholder="Masukkan nama Vendor disini"
        />
      </div>
      {/* Expense Date */}
      <div>
        <label htmlFor="expense_date" className="block text-sm font-medium mb-1">
          Tanggal Pembayaran
        </label>
        <Input
          id="expense_date"
          name="expense_date"
          type="date"
          value={form.expense_date.toISOString().split("T")[0]}
          onChange={
            (e) => setForm({
              ...form,
              expense_date: new Date(e.target.value)
            })
          }
        />
      </div>
      {/* Description */}
      <div>
        <label htmlFor="description" className="block text-sm font-medium mb-1">
          Deskripsi
        </label>
        <TextArea
          id="description"
          name="description"
          value={form.description}
          onChange={
            (e) => setForm({
              ...form,
              description: e.target.value
            })
          }
          placeholder="Masukkan deskripsi disini"
        />
      </div>
      {/* Amount */}
      <div>
        <label htmlFor="amount" className="block text-sm font-medium mb-1">
          Jumlah Pembayaran
        </label>
        <Input
          id="amount"
          name="amount"
          type="text"
          min="0"
          step="10000"
          value={form.amount ? form.amount.toLocaleString('id-ID') : ''}
          onChange={
            (e) => setForm({
              ...form,
              amount: handleNumericFormatChange(e.target.value)
            })
          }
          placeholder="Masukkan jumlah"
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
          Batal
        </Button>
        <Button type="submit">Submit</Button>
      </div>
    </Form>
  );
}