import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import {
  Collapsible,
  CollapsibleContent,
  CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
  SidebarGroup,
  SidebarGroupLabel,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  SidebarMenuSub,
  SidebarMenuSubButton,
  SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavItem } from '@/types';

export function NavMain({ items }: { items: NavItem[] }) {
  const { isCurrentUrl } = useCurrentUrl();
  const active = (item: NavItem) => !item.disabled && item.href !== undefined ? isCurrentUrl(item.href) : false;

  return (
    <SidebarGroup className="px-2 py-0">
      <SidebarGroupLabel>Menu Panel</SidebarGroupLabel>
      <SidebarMenu>
        {items.map((item) => {
          // Dropdown Navigation (Category)
          if (item.items && item.items.length > 0) {
            const isSubActive = item.items.some(active);
            return (
              <Collapsible
                key={`${item.title}:${isSubActive}`}
                asChild
                defaultOpen={isSubActive}
                className="group/collapsible"
              >
                <SidebarMenuItem>
                  <CollapsibleTrigger asChild>
                    <SidebarMenuButton
                      tooltip={{ children: item.title }}
                      isActive={active(item)}
                      variant="default"
                      className="cursor-pointer"
                    >
                      {item.icon && <item.icon />}
                      <span>{item.title}</span>
                      <ChevronRight className="ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90" />
                    </SidebarMenuButton>
                  </CollapsibleTrigger>
                  <CollapsibleContent>
                    <SidebarMenuSub>
                      {item.items.map((subItem) => !subItem.disabled && subItem.href === undefined ? null : (
                        <SidebarMenuSubItem key={subItem.title}>
                          <SidebarMenuSubButton asChild isActive={active(subItem)}>
                            {subItem.disabled ? (
                              <button type="button" disabled>
                                {subItem.icon && <subItem.icon />}
                                <span>{subItem.title}</span>
                              </button>
                            ) : subItem.href !== undefined ? (
                              <Link href={subItem.href}>
                                {subItem.icon && <subItem.icon />}
                                <span>{subItem.title}</span>
                              </Link>
                            ) : null}
                          </SidebarMenuSubButton>
                        </SidebarMenuSubItem>
                      ))}
                    </SidebarMenuSub>
                  </CollapsibleContent>
                </SidebarMenuItem>
              </Collapsible>
            );
          }

          // Standalone Navigation (No Dropdown Category)
          if (!item.disabled && item.href === undefined) { return null; }
          return (
            <SidebarMenuItem key={item.title}>
              <SidebarMenuButton
                variant="default"
                asChild
                isActive={active(item)}
                tooltip={{ children: item.title }}
              >
                {item.disabled ? (
                  <button type="button" disabled>
                    {item.icon && <item.icon />}
                    <span>{item.title}</span>
                  </button>
                ) : item.href !== undefined ? (
                  <Link href={item.href}>
                    {item.icon && <item.icon />}
                    <span>{item.title}</span>
                  </Link>
                ) : null}
              </SidebarMenuButton>
            </SidebarMenuItem>
          );
        })}
      </SidebarMenu>
    </SidebarGroup>
  );
}
