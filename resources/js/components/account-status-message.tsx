import { cn } from '@/lib/utils';

export default function AccountStatusMessage({
    message,
    className,
}: {
    message: string;
    className?: string;
}) {
    const paragraphs = message.split(/\r?\n\r?\n/);
    return (
        <div
            role="status"
            className={cn('space-y-3 whitespace-pre-line', className)}
        >
            {paragraphs.map((paragraph, index) => (
                <p
                    key={index}
                    className={
                        paragraphs.length > 1 && index === 0
                            ? 'font-semibold'
                            : undefined
                    }
                >
                    {paragraph}
                </p>
            ))}
        </div>
    );
}
