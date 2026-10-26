import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import type { DrawerFormProps } from '@/types/project/ui/drawer-form';

export default function DrawerForm({ isOpen, onClose, title, description, children }: DrawerFormProps) {
    return (
        <Sheet open={isOpen} onOpenChange={(open) => { if (!open) { onClose(); } }}>
            <SheetContent className="w-full overflow-y-auto bg-card sm:max-w-md">
                <SheetHeader className="border-b border-border px-6 py-5">
                    <SheetTitle>{title}</SheetTitle>
                    <SheetDescription>{description ?? 'Lengkapi formulir di bawah ini.'}</SheetDescription>
                </SheetHeader>
                {children}
            </SheetContent>
        </Sheet>
    );
}
