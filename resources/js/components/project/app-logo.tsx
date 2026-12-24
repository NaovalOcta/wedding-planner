import AppLogoIcon from '@/components/app-logo-icon';

type AppLogoProps = {
  compact?: boolean;
  sidebar?: boolean;
};

export default function AppLogo({ compact = false, sidebar = false }: AppLogoProps) {
  if (sidebar) {
    return (
      <>
        <div className={compact ? 'flex size-5 shrink-0 items-center justify-center' : 'overflow-hidden text-sidebar-primary-foreground size-10 flex aspect-square items-center justify-center rounded-md'}>
          <AppLogoIcon size="sm" className={compact ? 'h-auto w-full min-w-0' : undefined} aria-hidden="true" />
        </div>
        {!compact && <div className="ml-1 grid min-w-0 flex-1 text-left text-sm">
          <span className="mb-0.5 truncate leading-tight font-semibold text-base">
            Eternia
          </span>
          <span className="text-xs text-muted-foreground truncate leading-tight">
            Wedding Planner
          </span>
        </div>}
      </>
    );
  }

  return (
    <>
      <div className={compact ? 'flex size-5 shrink-0 items-center justify-center' : 'flex size-7 shrink-0 items-center justify-center'}>
        <AppLogoIcon size="sm" className="h-auto w-full min-w-0" aria-hidden="true" />
      </div>
      {!compact && <div className="ml-1 grid min-w-0 flex-1 text-left text-sm">
        <span className="mb-0.5 truncate leading-tight font-semibold">
          Wedding Planner
        </span>
      </div>}
    </>
  );
}
