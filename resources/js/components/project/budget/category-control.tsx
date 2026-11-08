import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectSeparator,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Check, Pencil, Plus, Trash2, X } from 'lucide-react';

type CategoryOption = {
    id: string;
    name: string;
    permissions: { update: boolean; delete: boolean };
};
type CategoryControlProps = {
    id?: string;
    categories: CategoryOption[];
    value: string;
    onSelect: (value: string) => void;
    canCreate: boolean;
    disabled: boolean;
    isSelectOpen: boolean;
    setIsSelectOpen: (open: boolean) => void;
    newCategory: string;
    setNewCategory: (name: string) => void;
    draftCategory: string;
    setDraftCategory: (name: string) => void;
    editCategory: string;
    setEditCategory: (name: string) => void;
    editTarget: string | null;
    setEditTarget: (id: string | null) => void;
    addCategory: () => void;
    categoryMutation: (deleting: boolean) => void;
    categoryError: string;
};

export default function CategoryControl({
    id = 'category',
    categories,
    value,
    onSelect,
    canCreate,
    disabled,
    isSelectOpen,
    setIsSelectOpen,
    newCategory,
    setNewCategory,
    draftCategory,
    setDraftCategory,
    editCategory,
    setEditCategory,
    editTarget,
    setEditTarget,
    addCategory,
    categoryMutation,
    categoryError,
}: CategoryControlProps) {
    const selected = categories.find((category) => category.id === value);
    return (
        <div>
            <label htmlFor={id} className="mb-1 block text-sm font-medium">
                Category <span className="text-red-500">*</span>
            </label>
            <Select
                open={isSelectOpen}
                onOpenChange={setIsSelectOpen}
                value={value}
                onValueChange={(value) => {
                    // The native select can emit an empty value before the draft option registers.
                    if (value) {
                        onSelect(value);
                    }
                }}
                disabled={disabled}
            >
                <SelectTrigger
                    id={id}
                    className="hover:border-accent w-full cursor-pointer capitalize"
                >
                    <SelectValue placeholder="Pilih kategori" />
                </SelectTrigger>
                <SelectContent className="capitalize">
                    {categories.map((category) => (
                        <SelectItem
                            key={category.id}
                            value={category.id}
                            className="cursor-pointer"
                        >
                            {category.name}
                        </SelectItem>
                    ))}
                    {draftCategory && (
                        <SelectItem value="__draft__">
                            {draftCategory}
                        </SelectItem>
                    )}
                    <SelectSeparator className="my-1.5" />
                    {canCreate && (
                        <div className="p-1.5">
                            <div className="relative flex items-center">
                                <Plus className="text-muted-foreground pointer-events-none absolute left-2.5 size-3.5" />
                                <Input
                                    disabled={disabled}
                                    value={newCategory}
                                    onChange={(event) =>
                                        setNewCategory(event.target.value)
                                    }
                                    placeholder="Kategori baru..."
                                    className="pr-2 pl-8 text-xs"
                                    onKeyDown={(event) => {
                                        event.stopPropagation();
                                        if (event.key === 'Enter') {
                                            event.preventDefault();
                                            addCategory();
                                        }
                                    }}
                                />
                            </div>
                            <p className="text-muted-foreground/80 mt-1 px-1 text-[11px]">
                                Tekan{' '}
                                <kbd className="text-foreground font-semibold">
                                    Enter
                                </kbd>{' '}
                                untuk menambah
                            </p>
                        </div>
                    )}
                </SelectContent>
            </Select>
            <div className="mt-4">
                {editTarget === null && (
                    <div className="flex items-center gap-2">
                        {(selected?.permissions.update ||
                            value === '__draft__') && (
                            <Button
                                disabled={disabled}
                                type="button"
                                size="xs"
                                variant="outline"
                                title="Edit Kategori"
                                className="text-muted-foreground hover:text-orange-400"
                                onClick={() => {
                                    setEditTarget(value);
                                    setEditCategory(
                                        selected?.name ?? draftCategory,
                                    );
                                }}
                            >
                                <Pencil className="size-4" />
                            </Button>
                        )}
                        {(selected?.permissions.delete ||
                            value === '__draft__') && (
                            <Button
                                disabled={disabled}
                                type="button"
                                size="xs"
                                variant="outline"
                                title="Hapus Kategori"
                                className="text-muted-foreground hover:text-destructive"
                                onClick={() => {
                                    if (selected) categoryMutation(true);
                                    else {
                                        setDraftCategory('');
                                        onSelect('');
                                    }
                                }}
                            >
                                <Trash2 className="size-4" />
                            </Button>
                        )}
                    </div>
                )}
                {editTarget !== null && (
                    <div className="mt-2 flex items-center gap-2">
                        <Input
                            disabled={disabled}
                            autoFocus
                            value={editCategory}
                            onChange={(event) =>
                                setEditCategory(event.target.value)
                            }
                            className="flex-1"
                            onKeyDown={(event) => {
                                if (event.key === 'Escape') {
                                    event.preventDefault();
                                    event.stopPropagation();
                                    setEditTarget(null);
                                }
                                if (event.key === 'Enter') {
                                    event.preventDefault();
                                    if (editTarget === '__draft__') {
                                        setDraftCategory(editCategory);
                                        setEditTarget(null);
                                    } else categoryMutation(false);
                                }
                            }}
                        />
                        <Button
                            disabled={disabled}
                            type="button"
                            size="xs"
                            variant="outline"
                            title="Simpan"
                            onClick={() => {
                                if (editTarget === '__draft__') {
                                    setDraftCategory(editCategory);
                                    setEditTarget(null);
                                } else categoryMutation(false);
                            }}
                        >
                            <Check className="size-4" />
                        </Button>
                        <Button
                            disabled={disabled}
                            type="button"
                            size="xs"
                            variant="outline"
                            title="Batal"
                            onClick={() => setEditTarget(null)}
                        >
                            <X className="size-4" />
                        </Button>
                    </div>
                )}
            </div>
            {categoryError && (
                <p role="alert" className="text-destructive text-sm">
                    {categoryError}
                </p>
            )}
        </div>
    );
}
