// import { Link } from '@inertiajs/react';
// import {
//   SidebarGroup,
//   SidebarGroupLabel,
//   SidebarMenu,
//   SidebarMenuButton,
//   SidebarMenuItem,
// } from '@/components/ui/sidebar';
// import type { NavItem } from '@/types';

// export function NavMain({ items }: { items: NavItem[] }) {
//   return (
//     <>
//       <SidebarGroup className="px-2 py-0">
//         <SidebarGroupLabel>Menu Panel</SidebarGroupLabel>
//         <SidebarMenu>
//           {items.map((item) => (
//             <SidebarMenuItem key={item.title}>
//               <SidebarMenuButton
//                 variant="default"
//                 asChild
//                 isActive={item.isActive}
//                 tooltip={{ children: item.title }}
//               >
//                 <Link href={item.href} prefetch>
//                   {item.icon && <item.icon />}
//                   <span>{item.title}</span>
//                 </Link>
//               </SidebarMenuButton>
//             </SidebarMenuItem>
//           ))}
//         </SidebarMenu>
//       </SidebarGroup>
//     </>
//   );
// }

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
import type { NavItem } from '@/types';

export function NavMain({ items }: { items: NavItem[] }) {
  return (
    <SidebarGroup className="px-2 py-0">
      <SidebarGroupLabel>Menu Panel</SidebarGroupLabel>
      <SidebarMenu>
        {items.map((item) => {
          // Dropdown Navigation (Category)
          if (item.items && item.items.length > 0) {
            const isSubActive = item.items.some((sub) => sub.isActive);
            return (
              <Collapsible
                key={item.title}
                asChild
                defaultOpen={item.isActive || isSubActive}
                className="group/collapsible"
              >
                <SidebarMenuItem>
                  <CollapsibleTrigger asChild>
                    <SidebarMenuButton
                      tooltip={{ children: item.title }}
                      isActive={item.isActive}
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
                      {item.items.map((subItem) => (
                        <SidebarMenuSubItem key={subItem.title}>
                          <SidebarMenuSubButton asChild isActive={subItem.isActive}>
                            <Link href={subItem.href!} prefetch>
                              {subItem.icon && <subItem.icon />}
                              <span>{subItem.title}</span>
                            </Link>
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
          return (
            <SidebarMenuItem key={item.title}>
              <SidebarMenuButton
                variant="default"
                asChild
                isActive={item.isActive}
                tooltip={{ children: item.title }}
              >
                <Link href={item.href!} prefetch>
                  {item.icon && <item.icon />}
                  <span>{item.title}</span>
                </Link>
              </SidebarMenuButton>
            </SidebarMenuItem>
          );
        })}
      </SidebarMenu>
    </SidebarGroup>
  );
}
