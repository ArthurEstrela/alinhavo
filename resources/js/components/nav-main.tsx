import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export function NavMain({ items = [], label }: { items: NavItem[]; label?: string }) {
    const page = usePage();
    const caminho = page.url.split('?')[0];

    return (
        <SidebarGroup className="px-2 py-0">
            {label && <SidebarGroupLabel className="text-[11px] tracking-[0.15em] text-[#9c9384]">{label}</SidebarGroupLabel>}
            <SidebarMenu>
                {items.map((item) => (
                    <SidebarMenuItem key={item.title}>
                        <SidebarMenuButton asChild size="lg" isActive={caminho === item.url || caminho.startsWith(item.url + '/')}>
                            <Link href={item.url} prefetch>
                                {item.icon && <item.icon />}
                                <span>{item.title}</span>
                                {!!item.badge && (
                                    <span className="bg-dourado text-grafite ml-auto rounded-full px-2 py-0.5 text-[11px] font-bold">
                                        {item.badge}
                                    </span>
                                )}
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}
