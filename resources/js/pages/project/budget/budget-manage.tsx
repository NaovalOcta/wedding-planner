import { Head, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ArrowUpDown, Filter } from 'lucide-react';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import BudgetForm from '@/components/project/budget/budget-form';
import BudgetTable from '@/components/project/budget/table';
import { useState } from 'react';
import { useBudgetExpenses } from '@/hooks/use-budget-expenses';
import type { BudgetPageProps } from '@/types/project/budget';
import { formatMoney, progressWidth, visibleBudgets } from '@/lib/budget';

export default function ManageBudget() {
    const { props } = usePage<BudgetPageProps>();
    return <ManageBudgetContent key={props.weddingId} page={props} />;
}

function ManageBudgetContent({ page }: { page: BudgetPageProps }) {
    const expenseState = useBudgetExpenses(page);
    const { open } = useDrawerForm();
    const {
        weddingId,
        budgets,
        availableCategories: categories,
        summary,
        permissions,
    } = page;
    const [category, setSelectedCategory] = useState('all');
    const selectedCategory =
        category === 'all' || categories.some((item) => item.id === category)
            ? category
            : 'all';
    const [search, setSearch] = useState('');
    const [sorting, setSorting] = useState('all');
    const [pending, setPending] = useState(false);
    const [notice, setNotice] = useState('');
    if (category !== selectedCategory) {
        setSelectedCategory(selectedCategory);
        setNotice(
            'Kategori tidak tersedia. Filter dan pilihan Budget telah direset.',
        );
    }
    const filteredBudgets = visibleBudgets(
        budgets,
        search,
        selectedCategory,
        sorting,
    );
    const handleCreateWithDrawer = () => {
        if (!permissions.create_budget || pending) return;
        open({
            title: 'Create New Budget',
            description:
                'Silahkan lengkapi data dibawah untuk membuat budget baru',
            guarded: true,
            scopeKey: weddingId,
            render: (controls) => <BudgetForm {...controls} />,
        });
    };
    return (
        <>
            <Head title="Manage Budget" />
            <div className="m-5 space-y-5 sm:m-10">
                {/* Header Section */}
                <div className="flex flex-col items-center justify-between gap-5 text-center break-all sm:break-normal lg:flex-row lg:text-start">
                    <div>
                        <h1 className="text-foreground text-3xl font-semibold">
                            Budget Management
                        </h1>
                        <p className="text-muted-foreground">
                            Kelola Budget pernikahan dibawah ini
                        </p>
                    </div>
                    {/* Add Budget */}
                    <Button
                        onClick={handleCreateWithDrawer}
                        disabled={!permissions.create_budget || pending}
                        className="hover:text-white"
                        asChild
                    >
                        <div className="flex flex-row items-center">
                            <i className="fa-solid fa-plus mr-2 hover:text-white"></i>
                            <p>Tambah Budget</p>
                        </div>
                    </Button>
                </div>
                {/* Dashboard Budget */}
                <div className="border-border bg-card flex w-full flex-col gap-4 rounded-xl border p-5 break-all shadow-sm sm:break-normal">
                    {/* Dashboard Card */}
                    <div className="border-border flex flex-wrap justify-between gap-5 border-b pb-4">
                        {/* Total Estimation */}
                        <div className="flex flex-col">
                            <span className="text-muted-foreground text-xs font-medium tracking-wider uppercase">
                                Total Estimasi
                            </span>
                            <span className="text-foreground text-2xl font-extrabold">
                                {formatMoney(summary.total_estimated_budget)}
                            </span>
                        </div>
                        {/* Detail Paid & Left */}
                        <div className="sm:border-border flex items-center gap-6 sm:border-l sm:pl-6">
                            <div className="flex flex-col">
                                <span className="text-muted-foreground text-xs font-medium">
                                    Terbayar
                                </span>
                                <span className="text-base font-bold text-emerald-600">
                                    {formatMoney(summary.total_paid_amount)}
                                </span>
                            </div>
                            <div className="bg-border hidden h-8 w-px sm:block" />
                            <div className="flex flex-col">
                                <span className="text-muted-foreground text-xs font-medium">
                                    Sisa Pembayaran
                                </span>
                                <span className="text-base font-bold text-rose-600">
                                    {formatMoney(summary.remaining_payment)}
                                </span>
                            </div>
                        </div>
                    </div>
                    <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <FinancialProgress
                            label="Penggunaan Anggaran"
                            percentage={summary.budget_utilization_percentage}
                            unavailable={
                                summary.total_estimated_budget === '0'
                                    ? 'Belum ada anggaran; persentase tidak tersedia'
                                    : 'Persentase tidak tersedia'
                            }
                        />
                        <FinancialProgress
                            label="Progress Pembayaran"
                            percentage={summary.payment_progress_percentage}
                            unavailable={
                                !summary.payment_data_complete
                                    ? 'Data pembayaran belum lengkap'
                                    : 'Belum ada pengeluaran'
                            }
                        >
                            {summary.payment_data_complete
                                ? `${formatMoney(summary.total_paid_amount)} dari ${formatMoney(summary.total_expense)} pengeluaran`
                                : `${summary.unknown_payment_expenses_count} Expense perlu diperbarui.`}
                        </FinancialProgress>
                    </div>
                </div>
                {/** Filter Section */}
                <div className="flex w-full flex-col justify-between gap-5 xl:flex-row">
                    {/* Search Bar */}
                    <SearchBar
                        id="search_bar"
                        name="search_bar"
                        placeholder="Cari Budget yang anda inginkan..."
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        disabled={pending}
                    />
                    <div className="flex w-auto flex-col items-start gap-5 sm:flex-row sm:items-center">
                        {/* Filter */}
                        <div className="flex w-full max-w-55 min-w-0 items-start gap-2 sm:min-w-55">
                            <Select
                                name="filter_status"
                                disabled={pending}
                                value={selectedCategory}
                                onValueChange={(value) =>
                                    setSelectedCategory(value)
                                }
                            >
                                <SelectTrigger className="border-border bg-card text-muted-foreground hover:text-accent hover:border-accent w-full cursor-pointer rounded-lg border px-4 py-2 text-sm capitalize outline-0">
                                    <div className="flex w-full items-center justify-between gap-5">
                                        <SelectValue placeholder="Filter" />
                                        <Filter className="size-5" />
                                    </div>
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        value="all"
                                        className="cursor-pointer"
                                    >
                                        All
                                    </SelectItem>
                                    {categories.map((category) => (
                                        <SelectItem
                                            key={category.id}
                                            value={category.id}
                                            className="cursor-pointer capitalize"
                                        >
                                            {category.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        {/* Sorting */}
                        <div className="flex w-full max-w-55 min-w-0 items-center gap-2 sm:min-w-55">
                            <Select
                                name="sorting_status"
                                value={sorting}
                                onValueChange={setSorting}
                                disabled={pending}
                            >
                                <SelectTrigger className="border-border bg-card text-muted-foreground hover:text-accent hover:border-accent w-full cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0">
                                    <div className="flex items-center justify-between gap-5">
                                        <SelectValue placeholder="Sort By" />
                                        <ArrowUpDown className="size-5" />
                                    </div>
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem
                                        value="all"
                                        className="cursor-pointer"
                                    >
                                        All
                                    </SelectItem>
                                    <SelectItem
                                        value="name_asc"
                                        className="cursor-pointer"
                                    >
                                        Name (A - Z)
                                    </SelectItem>
                                    <SelectItem
                                        value="name_desc"
                                        className="cursor-pointer"
                                    >
                                        Name (Z - A)
                                    </SelectItem>
                                    <SelectItem
                                        value="estimated_amount_asc"
                                        className="cursor-pointer"
                                    >
                                        Estimation (Asc)
                                    </SelectItem>
                                    <SelectItem
                                        value="estimated_amount_desc"
                                        className="cursor-pointer"
                                    >
                                        Estimation (Desc)
                                    </SelectItem>
                                    <SelectItem
                                        value="total_paid_asc"
                                        className="cursor-pointer"
                                    >
                                        Total Paid (Asc)
                                    </SelectItem>
                                    <SelectItem
                                        value="total_paid_desc"
                                        className="cursor-pointer"
                                    >
                                        Total Paid (Desc)
                                    </SelectItem>
                                    <SelectItem
                                        value="remaining_amount_asc"
                                        className="cursor-pointer"
                                    >
                                        Remaining (Asc)
                                    </SelectItem>
                                    <SelectItem
                                        value="remaining_amount_desc"
                                        className="cursor-pointer"
                                    >
                                        Remaining (Desc)
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>
                {notice && (
                    <p role="status" className="text-muted-foreground text-sm">
                        {notice}
                    </p>
                )}
                {/* Main Content Section */}
                <BudgetTable
                    budgets={filteredBudgets}
                    expenseState={expenseState}
                    selectionKey={`${weddingId}:${search}:${selectedCategory}`}
                    pending={pending}
                    onPendingChange={setPending}
                />
            </div>
        </>
    );
}

function FinancialProgress({
    label,
    percentage,
    unavailable,
    children,
}: {
    label: string;
    percentage: string | null;
    unavailable: string;
    children?: React.ReactNode;
}) {
    const width = progressWidth(percentage);
    const value =
        percentage === null ? undefined : Number(width.replace('%', ''));
    return (
        <div className="flex flex-col gap-2">
            <div className="flex flex-col items-center justify-between text-xs sm:flex-row">
                <span className="text-muted-foreground font-medium">
                    {label}
                </span>
                <span className="text-foreground font-bold">
                    {percentage === null ? unavailable : `${percentage}%`}
                </span>
            </div>
            <div
                className="bg-secondary h-2.5 w-full overflow-hidden rounded-full"
                role={value === undefined ? 'status' : 'progressbar'}
                aria-label={label}
                aria-valuemin={value === undefined ? undefined : 0}
                aria-valuemax={value === undefined ? undefined : 100}
                aria-valuenow={value}
                aria-valuetext={
                    percentage === null ? unavailable : `${percentage}%`
                }
            >
                <div
                    className="bg-primary h-full rounded-full transition-all duration-500 ease-in-out"
                    style={{ width }}
                />
            </div>
            {children && (
                <p className="text-muted-foreground text-xs">{children}</p>
            )}
        </div>
    );
}
