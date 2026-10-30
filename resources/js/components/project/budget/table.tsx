import BudgetTableContent from './table-content';
import type { BudgetDto, BudgetCategoryDto } from '@/types/project/budget';

export default function BudgetTable(props: {
    weddingId: number;
    budgets: BudgetDto[];
    availableCategories: BudgetCategoryDto[];
    canCreateCustomCategory: boolean;
}) {
    return (
        <div className="border-border bg-card overflow-x-auto rounded-md border shadow-sm">
            <table className="w-full text-left text-sm">
                <thead className="bg-muted/50 text-muted-foreground text-xs">
                    <tr>
                        {[
                            'Nama Budget',
                            'Kategori',
                            'Estimasi',
                            'Pengeluaran',
                            'Sisa Budget',
                            'Catatan',
                            'Aksi',
                        ].map((label) => (
                            <th key={label} scope="col" className="px-5 py-4">
                                {label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    <BudgetTableContent {...props} />
                </tbody>
            </table>
        </div>
    );
}
