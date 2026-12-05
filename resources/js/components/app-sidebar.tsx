import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    Boxes,
    Coins,
    Factory,
    FileText,
    Globe,
    House,
    Layers,
    Package,
    PackagePlus,
    Receipt,
    ReceiptText,
    RefreshCcw,
    Settings2,
    ShoppingBag,
    Tag,
    UserRound,
    Users,
} from 'lucide-react';
import AppLogo from './app-logo';

const itensLoja: NavItem[] = [
    { title: 'Início', url: '/inicio', icon: House },
    { title: 'Caixa', url: '/caixa', icon: ShoppingBag },
    { title: 'Vendas', url: '/vendas', icon: Receipt },
    { title: 'Trocas e vales', url: '/trocas', icon: RefreshCcw },
    { title: 'Produtos', url: '/produtos', icon: Tag },
    { title: 'Estoque', url: '/estoque', icon: Boxes },
    { title: 'Clientes', url: '/clientes', icon: UserRound },
];

const itensAdministracao: NavItem[] = [
    { title: 'Relatórios', url: '/relatorios', icon: BarChart3 },
    { title: 'Caixas', url: '/caixas', icon: Coins },
    { title: 'NFC-e', url: '/nfce', icon: ReceiptText },
    { title: 'Pedidos do site', url: '/pedidos', icon: Package },
    { title: 'Site', url: '/site', icon: Globe },
    { title: 'Notas de entrada', url: '/notas', icon: FileText },
    { title: 'Entradas', url: '/entradas', icon: PackagePlus },
    { title: 'Categorias', url: '/categorias', icon: Layers },
    { title: 'Fornecedores', url: '/fornecedores', icon: Factory },
    { title: 'Usuários', url: '/usuarios', icon: Users },
    { title: 'Configurações da loja', url: '/loja', icon: Settings2 },
];

export function AppSidebar() {
    const { auth, pedidosParaSeparar } = usePage<SharedData & { pedidosParaSeparar: number }>().props;
    const administracao = itensAdministracao.map((i) => (i.url === '/pedidos' ? { ...i, badge: pedidosParaSeparar } : i));

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="border-sidebar-border border-b py-4">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild className="hover:bg-transparent active:bg-transparent">
                            <Link href="/inicio" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="gap-4 pt-4">
                <NavMain items={itensLoja} />
                {auth.user.eAdministrador && <NavMain items={administracao} label="ADMINISTRAÇÃO" />}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
