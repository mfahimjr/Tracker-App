import {
  Bell,
  Calendar,
  CalendarDays,
  Clock,
  FolderKanban,
  FolderOpen,
  LayoutDashboard,
  MessagesSquare,
  Receipt,
  Settings,
  UserCircle,
  Users,
  type LucideIcon,
} from 'lucide-react'
import type { Role } from '../api/auth'

export interface NavItem {
  path: string
  label: string
  icon: LucideIcon
}

export interface NavGroup {
  label: string
  // Empty means every signed-in role. The server still enforces access; this only hides links.
  roles?: Role[]
  items: NavItem[]
}

// Billing is Admin and CEO only (spec 5.5). The prototype shows it to everyone; do not copy that.
export const NAV_GROUPS: NavGroup[] = [
  {
    label: 'Workspace',
    items: [
      { path: '/', label: 'Dashboard', icon: LayoutDashboard },
      { path: '/projects', label: 'Projects', icon: FolderKanban },
      { path: '/calendar', label: 'Calendar', icon: Calendar },
      { path: '/meetings', label: 'Meetings', icon: MessagesSquare },
    ],
  },
  {
    label: 'People',
    items: [
      { path: '/leave', label: 'Leave', icon: CalendarDays },
      { path: '/attendance', label: 'e-Attendance', icon: Clock },
      { path: '/relations', label: 'Relations', icon: Users },
    ],
  },
  {
    label: 'Finance',
    roles: ['CEO', 'Admin'],
    items: [{ path: '/billing', label: 'Billing', icon: Receipt }],
  },
  {
    label: 'Resources',
    items: [{ path: '/directories', label: 'Directories', icon: FolderOpen }],
  },
  // The System group replaces Account (phase 2 completion 26.1).
  {
    label: 'System',
    items: [
      { path: '/notifications', label: 'Notifications', icon: Bell },
      { path: '/settings', label: 'Settings', icon: Settings },
      { path: '/profile', label: 'Profile', icon: UserCircle },
    ],
  },
]

// Flat list of every item, used for page titles.
export const NAV: NavItem[] = NAV_GROUPS.flatMap((group) => group.items)

export function navFor(role: Role): NavGroup[] {
  return NAV_GROUPS.filter((group) => !group.roles || group.roles.includes(role))
}
