import { NavLink } from 'react-router-dom'
import { NAV } from '../config/navigation'

// Req 4.6: four primary links below 768px.
const PATHS = ['/', '/projects', '/leave', '/attendance']
const ITEMS = PATHS.map((path) => NAV.find((item) => item.path === path)).filter((item) => item !== undefined)

export function BottomNav() {
  return (
    <nav aria-label="Quick navigation" className="fixed inset-x-0 bottom-0 z-30 flex border-t border-bd bg-card md:hidden">
      {ITEMS.map((item) => (
        <NavLink
          key={item.path}
          to={item.path}
          end={item.path === '/'}
          className={({ isActive }) =>
            `flex flex-1 flex-col items-center gap-0.5 py-2 text-[11px] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ac ${
              isActive ? 'font-semibold text-ac' : 'text-mu'
            }`
          }
        >
          <item.icon className="size-5" aria-hidden="true" />
          {item.label}
        </NavLink>
      ))}
    </nav>
  )
}
