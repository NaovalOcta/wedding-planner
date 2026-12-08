import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import type { ChangeEvent } from 'react';
import InputError from '@/components/input-error';
import ProfilePhoto from '@/components/profile-photo';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { destroy, update } from '@/routes/profile-photo';

export default function ProfilePhotoControls({
    name,
    photoUrl,
    canRemovePhoto,
    contextQuery,
}: {
    name: string;
    photoUrl: string | null;
    canRemovePhoto: boolean;
    contextQuery: Record<string, string>;
}) {
    const [preview, setPreview] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string>();
    const [removeOpen, setRemoveOpen] = useState(false);
    const busy = useRef(false);
    const previewUrl = useRef<string | null>(null);
    const input = useRef<HTMLInputElement>(null);

    useEffect(
        () => () => {
            if (previewUrl.current) {
                URL.revokeObjectURL(previewUrl.current);
            }
        },
        [],
    );

    function finish() {
        if (previewUrl.current) {
            URL.revokeObjectURL(previewUrl.current);
            previewUrl.current = null;
        }
        setPreview(null);
        busy.current = false;
        setProcessing(false);
        if (input.current) {
            input.current.value = '';
        }
    }

    function upload(event: ChangeEvent<HTMLInputElement>) {
        const photo = event.target.files?.[0];
        if (!photo || busy.current) {
            return;
        }
        busy.current = true;
        setProcessing(true);
        setError(undefined);
        previewUrl.current = URL.createObjectURL(photo);
        setPreview(previewUrl.current);
        router.post(
            update.url({ query: contextQuery }),
            { _method: 'put', photo },
            {
                forceFormData: true,
                preserveScroll: true,
                preserveState: true,
                onError: (errors) => setError(errors.photo ?? errors.account),
                onFinish: finish,
            },
        );
    }

    function remove() {
        if (busy.current) {
            return;
        }
        busy.current = true;
        setProcessing(true);
        setError(undefined);
        router.delete(destroy.url({ query: contextQuery }), {
            preserveScroll: true,
            preserveState: true,
            onError: (errors) => setError(errors.photo ?? errors.account),
            onSuccess: () => setRemoveOpen(false),
            onFinish: finish,
        });
    }

    return (
        <div className="space-y-2">
            <div className="flex flex-col items-center gap-5 sm:flex-row">
                <div className="relative">
                    <ProfilePhoto
                        photoUrl={preview ?? photoUrl}
                        name={name}
                        size="lg"
                    />
                    <label
                        htmlFor="profile-photo"
                        title="Change Photo"
                        aria-label="Change Photo"
                        className="bg-sidebar-accent absolute -right-2 -bottom-1 flex cursor-pointer rounded-full border-2 border-slate-300 p-2 shadow-md hover:brightness-115"
                    >
                        <i
                            aria-hidden="true"
                            className="fa-solid fa-camera fa-md text-sidebar-accent-foreground"
                        />
                    </label>
                    <input
                        ref={input}
                        id="profile-photo"
                        name="photo"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        className="sr-only"
                        disabled={processing}
                        onChange={upload}
                    />
                </div>
                <div className="flex flex-col gap-2 text-center sm:text-left">
                    <span className="font-semibold">{name}</span>
                    <label
                        htmlFor="profile-photo"
                        className="text-primary cursor-pointer text-xs font-semibold hover:brightness-115"
                    >
                        Change Photo
                    </label>
                    {canRemovePhoto && (
                        <Dialog
                            open={removeOpen}
                            onOpenChange={(open) => {
                                if (!processing) {
                                    setRemoveOpen(open);
                                }
                            }}
                        >
                            <DialogTrigger asChild>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    data-settings-action
                                    disabled={processing}
                                    className="justify-start text-xs text-red-600"
                                >
                                    Remove Photo
                                </Button>
                            </DialogTrigger>
                            <DialogContent
                                className="settings-presentation"
                                onEscapeKeyDown={(event) => {
                                    if (processing) {
                                        event.preventDefault();
                                    }
                                }}
                                onInteractOutside={(event) => {
                                    if (processing) {
                                        event.preventDefault();
                                    }
                                }}
                            >
                                <DialogTitle>Remove profile photo?</DialogTitle>
                                <DialogDescription>
                                    Your initials will be displayed in place of your
                                    photo.
                                </DialogDescription>
                                <InputError message={error} />
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            disabled={processing}
                                        >
                                            Cancel
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="button"
                                        disabled={processing}
                                        onClick={remove}
                                    >
                                        {processing && <Spinner />}Remove Photo
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    )}
                </div>
                {processing && (
                    <span
                        role="status"
                        className="text-muted-foreground text-sm"
                    >
                        Updating photo...
                    </span>
                )}
            </div>
            <InputError message={error} />
        </div>
    );
}
