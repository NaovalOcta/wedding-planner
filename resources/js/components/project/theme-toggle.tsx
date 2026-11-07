import { Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useAppearance } from '@/hooks/use-appearance';

export function ThemeToggle() {
  const { resolvedAppearance, updateAppearance } = useAppearance();

  const toggleTheme = () => {
    updateAppearance(resolvedAppearance === 'dark' ? 'light' : 'dark');
  };

  return (
    <Button
      variant="ghost"
      size="icon"
      onClick={toggleTheme}
      className="size-9 rounded-full text-muted-foreground hover:text-foreground cursor-pointer"
      title={`Beralih ke mode ${resolvedAppearance === 'dark' ? 'terang' : 'gelap'}`}
    >
      {resolvedAppearance === 'dark' ? (
        <Sun className="size-4.5 text-amber-400 transition-transform duration-300 rotate-0 scale-100" />
      ) : (
        <Moon className="size-4.5 text-slate-700 transition-transform duration-300 rotate-0 scale-100" />
      )}
      <span className="sr-only">Toggle theme</span>
    </Button>
  );
}