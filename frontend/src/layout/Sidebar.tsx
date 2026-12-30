import { PanelLeftClose, PanelLeftOpen } from 'lucide-react'
import { NavLink } from 'react-router-dom'
import { navFor } from '../config/navigation'
import { useMe } from '../store/useMe'

interface SidebarProps {
  collapsed: boolean
  onToggle: () => void
}

const FOCUS = 'focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-white'

// Expanded 256px, collapsed 72px (design). Hidden below 768px; the drawer replaces it (task 10.3).
export function Sidebar({ collapsed, onToggle }: SidebarProps) {
  const me = useMe()
  return (
    <nav
      aria-label="Primary"
      className={`fixed inset-y-0 left-0 hidden flex-col overflow-y-auto bg-nav py-5 transition-[width] md:flex ${collapsed ? 'w-18 px-2.5' : 'w-64 px-3.5'}`}
    >
      <div className={`mb-6 flex ${collapsed ? 'flex-col items-center gap-2' : 'items-center gap-2.5 px-2'}`}>
        <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-grad-primary text-sm font-bold text-white shadow-pop">T</span>
        {!collapsed && <span className="text-lg font-semibold tracking-tight text-white">Tracker</span>}
        <button
          type="button"
          onClick={onToggle}
          aria-expanded={!collapsed}
          aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
          className={`grid size-9 shrink-0 place-items-center rounded-lg text-navt hover:bg-white/5 hover:text-white ${FOCUS} ${collapsed ? '' : 'ml-auto'}`}
        >
          {collapsed ? <PanelLeftOpen className="size-4" aria-hidden="true" /> : <PanelLeftClose className="size-4" aria-hidden="true" />}
        </button>
      </div>
      <div className="flex-1">
        {navFor(me.role).map((group) => (
          <div key={group.label} className="mb-3">
            {collapsed ? (
              <hr className="mx-2 mb-2 border-white/10" aria-hidden="true" />
            ) : (
              <p className="mb-2 px-3 text-[11px] font-semibold tracking-wider text-navt/70 uppercase">{group.label}</p>
            )}
            {group.items.map((item) => (
              <NavLink
                key={item.path}
                to={item.path}
                end={item.path === '/'}
                title={collapsed ? item.label : undefined}
                aria-label={collapsed ? item.label : undefined}
                className={({ isActive }) =>
                  `mb-1 flex items-center rounded-lg py-2.5 text-sm transition ${FOCUS} ${collapsed ? 'justify-center px-0' : 'gap-2 px-3'} ${
                    isActive ? 'bg-grad-primary font-medium text-white shadow-pop' : 'text-navt hover:bg-white/5 hover:text-white'
                  }`
                }
              >
                <item.icon className="size-4 shrink-0" aria-hidden="true" />
                {!collapsed && item.label}
              </NavLink>
            ))}
          </div>
        ))}
      </div>
    </nav>
  )
}
