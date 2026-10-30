import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import type { DrawerFormProps } from '@/types/project/ui/drawer-form';
import { PanelLeftClose } from 'lucide-react';
import { Button } from '@/components/ui/button';

export default function DrawerForm({ isOpen, onClose, title, description, children, appearance }: DrawerFormProps) {
    return (
        <Sheet open={isOpen} onOpenChange={(open) => { if (!open) { onClose(); } }}>
            <SheetContent className={`w-full overflow-y-auto bg-card sm:max-w-md ${appearance === 'ctm' ? 'gap-0' : ''}`} overlayClassName={appearance === 'ctm' ? 'bg-black/30' : undefined} hideClose={appearance === 'ctm'}>
                <SheetHeader className={appearance === 'ctm' ? 'flex flex-col items-center justify-between gap-2 border-b border-border px-10 py-5 text-center sm:flex-row sm:text-left' : 'border-b border-border px-6 py-5'}>
                    {appearance === 'ctm' ? <><div><SheetTitle>{title}</SheetTitle><SheetDescription>{description ?? 'Lengkapi formulir di bawah ini.'}</SheetDescription></div><Button type="button" variant="ghost" size="sm" onClick={onClose} aria-label="Close"><PanelLeftClose className="size-5" /></Button></> : <><SheetTitle>{title}</SheetTitle><SheetDescription>{description ?? 'Lengkapi formulir di bawah ini.'}</SheetDescription></>}
                </SheetHeader>
                {appearance === 'ctm' ? <div className="overflow-y-auto p-4">{children}</div> : children}
            </SheetContent>
        </Sheet>
    );
}
