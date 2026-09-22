import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { User } from '@/types';
import { cva, VariantProps } from 'class-variance-authority';
import { cn } from 'cn';

const profilePhotoVariants = cva(
  "border border-border shadow-sm overflow-hidden rounded-full",
  {
    variants: {
      size: {
        sm: "h-8 w-8",
        md: "h-12 w-12",
        lg: "h-18 w-18 text-2xl",
      },
    },
    defaultVariants: {
      size: "sm",
    },
  }
)

export default function ProfilePhoto({ avatar, name, size }: User & VariantProps<typeof profilePhotoVariants>) {
  const getInitials = useInitials();

  return (
    <Avatar
      className={cn(profilePhotoVariants({ size }))}>
      <AvatarImage src={avatar} alt={name} />
      <AvatarFallback className="text-white dark:bg-neutral-700 dark:text-white">
        {getInitials(name)}
      </AvatarFallback>
    </Avatar>
  )
}