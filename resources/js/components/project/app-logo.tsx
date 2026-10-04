import AppLogoIcon from '@/components/project/app-logo-icon';

export default function AppLogo() {
  return (
    <>
      <div className="overflow-hidden text-sidebar-primary-foreground size-10 flex aspect-square items-center justify-center rounded-md">
        <AppLogoIcon size="sm" className="size-5 fill-current text-white dark:text-black" />
      </div>
      <div className="ml-1 grid flex-1 text-left text-sm">
        <span className="mb-0.5 truncate leading-tight font-semibold text-base">
          Eternia
        </span>
        <span className="text-xs text-muted-foreground truncate leading-tight">
          Wedding Planner
        </span>
      </div>
    </>
  );
}
