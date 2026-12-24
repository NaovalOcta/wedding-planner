import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';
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

type IsActive = (item: NavItem) => boolean;

function MenuItem({ item, active }: { item: NavItem; active: IsActive }) {
  if (!item.disabled && item.href === undefined) { return null; }

  return (
    <SidebarMenuItem>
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
          <Link href={item.href} aria-current={active(item) ? 'page' : undefined}>
            {item.icon && <item.icon />}
            <span>{item.title}</span>
          </Link>
        ) : null}
      </SidebarMenuButton>
    </SidebarMenuItem>
  );
}

function MenuGroup({ item, active, flatten }: { item: NavItem; active: IsActive; flatten: boolean }) {
  const children = item.items ?? [];
  const isSubActive = children.some(active);
  const [open, setOpen] = useState(isSubActive);

  if (flatten) {
    return children.map((child, index) => (
      <MenuItem key={`${child.title}:${index}`} item={child} active={active} />
    ));
  }

  return (
    <Collapsible
      asChild
      open={open}
      onOpenChange={setOpen}
      className="group/collapsible"
    >
      <SidebarMenuItem>
        <CollapsibleTrigger asChild>
          <SidebarMenuButton
            tooltip={{ children: item.title }}
            isActive={isSubActive}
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
            {children.map((subItem, index) => !subItem.disabled && subItem.href === undefined ? null : (
              <SidebarMenuSubItem key={`${subItem.title}:${index}`}>
                <SidebarMenuSubButton asChild isActive={active(subItem)}>
                  {subItem.disabled ? (
                    <button type="button" disabled>
                      {subItem.icon && <subItem.icon />}
                      <span>{subItem.title}</span>
                    </button>
                  ) : subItem.href !== undefined ? (
                    <Link href={subItem.href} aria-current={active(subItem) ? 'page' : undefined}>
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

export function NavMain({ items, flattenGroups = false }: { items: NavItem[]; flattenGroups?: boolean }) {
  const { isCurrentUrl } = useCurrentUrl();
  const active = (item: NavItem) =>
    !item.disabled &&
    item.href !== undefined &&
    (item.isActive ?? isCurrentUrl(item.href));

  return (
    <SidebarGroup className="px-2 py-0">
      <SidebarGroupLabel>Menu Panel</SidebarGroupLabel>
      <SidebarMenu>
        {items.map((item, index) => {
          // Dropdown Navigation (Category)
          if (item.items && item.items.length > 0) {
            const isSubActive = item.items.some(active);
            return (
              <MenuGroup
                key={`${item.title}:${index}:${isSubActive}`}
                item={item}
                active={active}
                flatten={flattenGroups}
              />
            );
          }

          // Standalone Navigation (No Dropdown Category)
          return <MenuItem key={`${item.title}:${index}`} item={item} active={active} />;
        })}
      </SidebarMenu>
    </SidebarGroup>
  );
}
