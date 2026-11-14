import { withStringRouteIds } from '@/lib/wayfinder-route-ids';
import { Head, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef } from 'react';
import { index } from '@/actions/App/Http/Controllers/WeddingVendorController';
import { Button } from '@/components/ui/button';
import { SearchBar } from '@/components/search-bar';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger as PageSizeTrigger,
} from '@/components/ui/select';
import { SelectTrigger, SelectValue } from '@radix-ui/react-select';
import { ArrowUpDown, Filter } from 'lucide-react';
import { useDrawerForm } from '@/hooks/use-drawer-form';
import type {
    WeddingVendorIndexProps,
    WeddingVendorFilters,
} from '@/types/project/vendor';
import {
    vendorBookingLabels,
    vendorRecovery,
    vendorRange,
} from '@/lib/wedding-vendor';
import VendorForm from '@/components/project/vendor/vendor-form';
import VendorTable from '@/components/project/vendor/table';
export default function ManageVendor(props: WeddingVendorIndexProps) {
    const { weddingId, vendors, filters, permissions, availableCategories } =
        props;
    const { open } = useDrawerForm();
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const cancel = useRef<(() => void) | null>(null);
    const recovered = useRef(false);
    useEffect(
        () => () => {
            if (timer.current) clearTimeout(timer.current);
            cancel.current?.();
        },
        [],
    );
    const visit = useCallback(
        (
            changes: Partial<WeddingVendorFilters>,
            replace = false,
            recovering = false,
        ) => {
            if (!recovering) recovered.current = false;
            if (timer.current) clearTimeout(timer.current);
            cancel.current?.();
            router.get(
                withStringRouteIds(index.url)({ wedding: weddingId }),
                { ...filters, page: 1, ...changes },
                {
                    preserveState: true,
                    preserveScroll: true,
                    replace,
                    onCancelToken: (token) => {
                        cancel.current = () => token.cancel();
                    },
                },
            );
        },
        [filters, weddingId],
    );
    useEffect(() => {
        const target = vendorRecovery(
            filters.page,
            vendors.meta.last_page,
            recovered.current,
        );
        if (target !== null) {
            recovered.current = true;
            visit({ page: target }, true, true);
        }
    }, [filters.page, vendors.meta.last_page, visit]);
    const handleCreateWithDrawer = () => {
        if (!permissions.create) return;
        open({
            guarded: true,
            scopeKey: weddingId,
            title: 'Create New Vendor',
            description:
                'Silahkan lengkapi data dibawah untuk membuat vendor baru',
            render: (controls) => <VendorForm {...controls} />,
        });
    };
    const sortValue =
        filters.sort === 'vendor_name'
            ? `name_${filters.direction}`
            : filters.sort === 'priority'
              ? `priority_${filters.direction}`
              : filters.sort === 'created_at'
                ? filters.direction === 'desc'
                    ? 'newest'
                    : 'oldest'
                : 'all';
    return (
        <>
            <Head title="Manage Vendor" />
            <div className="m-5 space-y-5 sm:m-10">
                <div className="flex flex-col items-center justify-between gap-5 text-center break-all sm:break-normal lg:flex-row lg:text-start">
                    <div>
                        <h1 className="text-foreground text-3xl font-semibold">
                            Vendor Management
                        </h1>
                        <p className="text-muted-foreground">
                            Kelola Vendor pernikahan dibawah ini
                        </p>
                    </div>
                    {/* Add Vendor */}
                    {permissions.create && (
                        <Button
                            onClick={handleCreateWithDrawer}
                            className="hover:text-white"
                            asChild
                        >
                            <div className="flex flex-row items-center">
                                <i className="fa-solid fa-plus mr-2 hover:text-white"></i>
                                <p>Tambah Vendor</p>
                            </div>
                        </Button>
                    )}
                </div>
                {/** Search Section */}
                <div className="flex w-full flex-col justify-between gap-5 2xl:flex-row">
                    {/* Search Bar */}
                    <SearchBar
                        key={filters.q}
                        defaultValue={filters.q}
                        onChange={(event) => {
                            const q = event.target.value;
                            if (timer.current) clearTimeout(timer.current);
                            cancel.current?.();
                            timer.current = setTimeout(
                                () => visit({ q }, true),
                                300,
                            );
                        }}
                        id="search_bar"
                        name="search_bar"
                        placeholder="Cari Vendor yang anda inginkan..."
                    />
                    {/** Filter and Sort Section */}
                    <div className="flex w-full flex-col items-end gap-5 md:flex-row">
                        {/* Vendor Category Filter */}
                        <div className="flex w-full min-w-0 items-start gap-2 md:max-w-50 md:min-w-50">
                            <Select
                                name="category_filter"
                                value={filters.budget_category_id ?? 'all'}
                                onValueChange={(value) =>
                                    visit({
                                        budget_category_id:
                                            value === 'all' ? undefined : value,
                                    })
                                }
                            >
                                <SelectTrigger className="border-border bg-card text-muted-foreground hover:text-accent hover:border-accent w-full cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0">
                                    <div className="flex w-full items-center justify-between gap-5 capitalize">
                                        <SelectValue placeholder="Category Filter" />
                                        <Filter className="size-4.5" />
                                    </div>
                                </SelectTrigger>
                                <SelectContent className="capitalize">
                                    <SelectItem
                                        value="all"
                                        className="cursor-pointer"
                                    >
                                        All
                                    </SelectItem>
                                    {availableCategories.map((category) => (
                                        <SelectItem
                                            key={category.id}
                                            value={category.id}
                                            className="cursor-pointer"
                                        >
                                            {category.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        {/* Vendor Status Filter */}
                        <div className="flex w-full min-w-0 items-start gap-2 md:max-w-50 md:min-w-50">
                            <Select
                                name="status_filter"
                                value={filters.booking_status ?? 'all'}
                                onValueChange={(value) => {
                                    if (value === 'all')
                                        visit({ booking_status: undefined });
                                    else if (
                                        value === 'not_booked' ||
                                        value === 'booked' ||
                                        value === 'cancelled'
                                    )
                                        visit({ booking_status: value });
                                }}
                            >
                                <SelectTrigger className="border-border bg-card text-muted-foreground hover:text-accent hover:border-accent w-full cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0">
                                    <div className="flex w-full items-center justify-between gap-5 capitalize">
                                        <SelectValue placeholder="Status Filter" />
                                        <Filter className="size-4.5" />
                                    </div>
                                </SelectTrigger>
                                <SelectContent className="capitalize">
                                    <SelectItem
                                        value="all"
                                        className="cursor-pointer"
                                    >
                                        All
                                    </SelectItem>
                                    {Object.entries(vendorBookingLabels).map(
                                        ([status, label]) => (
                                            <SelectItem
                                                key={status}
                                                value={status}
                                                className="cursor-pointer"
                                            >
                                                {label}
                                            </SelectItem>
                                        ),
                                    )}
                                </SelectContent>
                            </Select>
                        </div>
                        {/* Sorting */}
                        <div className="flex w-full min-w-0 items-center gap-2 md:max-w-50 md:min-w-50">
                            <Select
                                name="sorting_status"
                                value={sortValue}
                                onValueChange={(value) => {
                                    if (
                                        value === 'name_asc' ||
                                        value === 'name_desc'
                                    )
                                        visit({
                                            sort: 'vendor_name',
                                            direction:
                                                value === 'name_asc'
                                                    ? 'asc'
                                                    : 'desc',
                                        });
                                    else if (
                                        value === 'priority_asc' ||
                                        value === 'priority_desc'
                                    )
                                        visit({
                                            sort: 'priority',
                                            direction:
                                                value === 'priority_asc'
                                                    ? 'asc'
                                                    : 'desc',
                                        });
                                    else
                                        visit({
                                            sort: 'created_at',
                                            direction:
                                                value === 'oldest'
                                                    ? 'asc'
                                                    : 'desc',
                                        });
                                }}
                            >
                                <SelectTrigger className="border-border bg-card text-muted-foreground hover:text-accent hover:border-accent w-full cursor-pointer rounded-lg border px-4 py-2 text-sm outline-0">
                                    <div className="flex items-center justify-between gap-5">
                                        <SelectValue placeholder="Sort By" />
                                        <ArrowUpDown className="size-4.5" />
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
                                        value="newest"
                                        className="cursor-pointer"
                                    >
                                        Date (Newest)
                                    </SelectItem>
                                    <SelectItem
                                        value="oldest"
                                        className="cursor-pointer"
                                    >
                                        Date (Oldest)
                                    </SelectItem>
                                    <SelectItem
                                        value="priority_asc"
                                        className="cursor-pointer"
                                    >
                                        Priority (Asc)
                                    </SelectItem>
                                    <SelectItem
                                        value="priority_desc"
                                        className="cursor-pointer"
                                    >
                                        Priority (Desc)
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </div>
                {/* Main Content Section */}
                <VendorTable vendors={vendors.data} />
                <div
                    className="flex flex-wrap items-center justify-between gap-3"
                    aria-label="Vendor pagination"
                >
                    <span className="text-muted-foreground text-sm">
                        {vendorRange(vendors.meta)}
                    </span>
                    <div className="flex flex-wrap items-center gap-3">
                        <label htmlFor="vendor-per-page" className="text-sm">
                            Tampilkan
                        </label>
                        <Select
                            value={String(filters.per_page)}
                            onValueChange={(value) =>
                                visit({ per_page: parseInt(value, 10) })
                            }
                        >
                            <PageSizeTrigger
                                id="vendor-per-page"
                                aria-label="Vendor per halaman"
                            >
                                <SelectValue />
                            </PageSizeTrigger>
                            <SelectContent>
                                {[15, 30, 50, 100].map((size) => (
                                    <SelectItem key={size} value={String(size)}>
                                        {size}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <span className="text-sm">baris per halaman</span>
                        <Button
                            variant="outline"
                            disabled={vendors.meta.current_page <= 1}
                            onClick={() =>
                                visit({ page: vendors.meta.current_page - 1 })
                            }
                        >
                            Previous
                        </Button>
                        <span className="text-sm">
                            {vendors.meta.current_page} /{' '}
                            {vendors.meta.last_page}
                        </span>
                        <Button
                            variant="outline"
                            disabled={
                                vendors.meta.current_page >=
                                vendors.meta.last_page
                            }
                            onClick={() =>
                                visit({ page: vendors.meta.current_page + 1 })
                            }
                        >
                            Next
                        </Button>
                    </div>
                </div>
            </div>
        </>
    );
}
