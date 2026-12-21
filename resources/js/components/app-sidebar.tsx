import { Link, usePage } from '@inertiajs/react';
import {
    Building2,
    FileText,
    Images,
    Inbox,
    KanbanSquare,
    LayoutGrid,
    ListChecks,
    Route as RouteIcon,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { dashboard, inbox } from '@/routes';
import admin from '@/routes/admin';
import media from '@/routes/media';
import projects from '@/routes/projects';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { auth, badges } = usePage().props;
    const { currentUrl } = useCurrentUrl();
    const isDirector = auth.user?.is_director ?? false;

    const onProject =
        currentUrl === '/projects' ||
        (/^\/projects\/\d+/.test(currentUrl) &&
            !currentUrl.startsWith('/projects/board'));

    const work: NavItem[] = [
        { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
        { title: 'Inbox', href: inbox(), icon: Inbox, badge: badges?.inbox },
        {
            title: 'Projects',
            href: projects.index(),
            icon: ListChecks,
            isActive: onProject,
        },
        { title: 'Board', href: projects.board(), icon: KanbanSquare },
        {
            title: 'Media library',
            href: media.index(),
            icon: Images,
            badge: isDirector ? badges?.media_pending : undefined,
        },
    ];

    const setup: NavItem[] = [
        {
            title: 'Brief forms',
            href: admin.forms.index(),
            icon: FileText,
            isActive: currentUrl.startsWith('/admin/forms'),
        },
        {
            title: 'Journeys',
            href: admin.journeys.index(),
            icon: RouteIcon,
            isActive: currentUrl.startsWith('/admin/journeys'),
        },
        { title: 'People', href: admin.users.index(), icon: Users },
        { title: 'Companies', href: admin.companies.index(), icon: Building2 },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="gap-4">
                <NavMain items={work} />
                {isDirector && <NavMain label="Set-up" items={setup} />}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
