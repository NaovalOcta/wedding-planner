import { createInertiaApp, usePage } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import ProjectLayout from '@/layouts/project-layout';
import AuthLayout from '@/layouts/auth-layout';
import WeddingProjectLayout from './layouts/wedding-project-layout';
import MainSettingsLayout from '@/layouts/settings/layout';
import RsvpSelfRegistration from './pages/project/rsvp/rsvp-self-registration';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
  title: (title) => (title ? `${title} - ${appName}` : appName),
  /**
   * @Description
   * - Choose a main layout based on current route.tsx
   * - Can't Receive Custom Props (Data from controller)
   * - Receive Automatic Props from Inertia:
   *   - Component File - (Examp: /auth/register)
   *   - Page   - (Examp: <Register />)
   * 
   * @param name get current route name.
   * @returns return layout component based of current route name.
   */
  layout: (name) => {
    switch (true) {
      case name.startsWith('auth/'):
        return AuthLayout;
      case name.includes('settings/'):
        return MainSettingsLayout;
      case name.includes('invited_projects/'):
        return WeddingProjectLayout;
      case name.includes('self-registration'):
        return RsvpSelfRegistration;
      default:
        return ProjectLayout;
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
