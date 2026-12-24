import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import GuestInvitationLayout from '@/layouts/guest-invitation-layout';
import WeddingProjectLayout from '@/layouts/wedding-project-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
  title: (title) => (title ? `${title} - ${appName}` : appName),
  // Choose a main layout based of current route.tsx
  layout: (name, page) => {
    const context = page.props.navigationContext;
    const outer = context !== null && typeof context === 'object' && 'state' in context && context.state === 'ready' && 'origin' in context && context.origin === 'invited-projects' ? WeddingProjectLayout : AppLayout;
    switch (true) {
      case name.startsWith('guest-invitations/'):
        return GuestInvitationLayout;
      case name.startsWith('auth/'):
        return AuthLayout;
      case name.startsWith('settings/') || name === 'weddings/information':
        return [outer, SettingsLayout];
      default:
        return outer;
    }
  },
  strictMode: true,
  withApp(app) {
    return (
      <TooltipProvider delayDuration={0}>
        {app}
        <Toaster />
      </TooltipProvider>
    );
  },
  progress: {
    color: '#4B5563',
  },
});

// This will set light / dark mode on load...
initializeTheme();
