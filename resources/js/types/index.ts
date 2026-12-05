import { LucideIcon } from 'lucide-react';

export interface Auth {
    user: User;
    loja: Loja;
}

export interface Loja {
    id: number;
    nome: string;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    badge?: number;
}

export interface SharedData {
    name: string;
    auth: Auth;
    flash: { sucesso?: string | null };
    [key: string]: unknown;
}

export type Perfil = 'administrador' | 'vendedor';

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    perfil: Perfil;
    eAdministrador: boolean;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
}
