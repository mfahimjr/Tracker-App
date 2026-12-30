import { NAV_GROUPS } from '../config/navigation'

export interface PageInfo {
  title: string
  group: string | null
}

// Resolves the current path to its nav label and group. Unknown paths fall back to the path itself.
export function pageInfo(pathname: string): PageInfo {
  for (const group of NAV_GROUPS) {
    const item = group.items.find((i) => (i.path === '/' ? pathname === '/' : pathname === i.path || pathname.startsWith(`${i.path}/`)))
    if (item) return { title: item.label, group: group.label }
  }
  return { title: 'Tracker', group: null }
}
