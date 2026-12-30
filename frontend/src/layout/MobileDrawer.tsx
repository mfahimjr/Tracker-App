import { X } from 'lucide-react'
import { useEffect, useRef } from 'react'
import { NavLink, useLocation } from 'react-router-dom'
import { navFor } from '../config/navigation'
import { useMe } from '../store/useMe'
import { DemoBadge } from './DemoBadge'

interface MobileDrawerProps {
  open: boolean
  onClose: () => void
}

const FOCUSABLE = 'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'

// Req 4.5, 4.6: dialog-pattern drawer below 768px with focus trap, Escape to close and focus return.
export function MobileDrawer({ open, onClose }: MobileDrawerProps) {
  const me = useMe()
  const { pathname } = useLocation()
  const panelRef = useRef<HTMLDivElement>(null)
  const closeRef = useRef<HTMLButtonElement>(null)
  const onCloseRef = useRef(onClose)
  const firstPath = useRef(pathname)

  useEffect(() => {
    onCloseRef.current = onClose
  })

  // Close after navigating.
  useEffect(() => {
    if (pathname !== firstPath.current) {
      firstPath.current = pathname
      onCloseRef.current()
    }
  }, [pathname])

  useEffect(() => {
    if (!open) return
    const opener = document.activeElement instanceof HTMLElement ? document.activeElement : null
    closeRef.current?.focus()

    function onKeyDown(event: KeyboardEvent) {
      if (event.key === 'Escape') {
        event.preventDefault()
        onCloseRef.current()
        return
      }
      if (event.key !== 'Tab' || !panelRef.current) return
      const items = Array.from(panelRef.current.querySelectorAll<HTMLElement>(FOCUSABLE))
      if (items.length === 0) return
      const first = items[0]
      const last = items[items.length - 1]
      const active = document.activeElement
      if (event.shiftKey && (active === first || !panelRef.current.contains(active))) {
        event.preventDefault()
        last.focus()
      } else if (!event.shiftKey && (active === last || !panelRef.current.contains(active))) {
        event.preventDefault()
        first.focus()
      }
    }

    document.addEventListener('keydown', onKeyDown)
    // Hide the page behind the drawer from scroll while open.
    const overflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    return () => {
      document.removeEventListener('keydown', onKeyDown)
      document.body.style.overflow = overflow
      opener?.focus()
    }
  }, [open])

  if (!open) return null

  return (
    <div className="fixed inset-0 z-40 md:hidden">
      <div className="absolute inset-0 bg-black/50" onClick={onClose} aria-hidden="true" />
      <div
        ref={panelRef}
        role="dialog"
        aria-modal="true"
        aria-label="Navigation menu"
        className="absolute inset-y-0 left-0 flex w-72 max-w-[85vw] flex-col overflow-y-auto bg-nav px-3.5 py-5"
      >
        <div className="mb-6 flex items-center justify-between px-2">
          <span className="flex items-center gap-2.5">
            <span className="grid size-9 place-items-center rounded-xl bg-grad-primary text-sm font-bold text-white shadow-pop">T</span>
            <span className="text-lg font-semibold tracking-tight text-white">Tracker</span>
          </span>
          <button
            ref={closeRef}
            type="button"
            onClick={onClose}
            aria-label="Close navigation menu"
            className="grid size-9 place-items-center rounded-lg text-navt hover:bg-white/5 hover:text-white focus-visible:outline-2 focus-visible:outline-white"
          >
            <X className="size-5" aria-hidden="true" />
          </button>
        </div>
        <div className="mb-4 px-2">
          <DemoBadge />
        </div>
        <nav aria-label="Mobile primary" className="flex-1">
          {navFor(me.role).map((group) => (
            <div key={group.label} className="mb-3">
              <p className="mb-2 px-3 text-[11px] font-semibold tracking-wider text-navt/70 uppercase">{group.label}</p>
              {group.items.map((item) => (
                <NavLink
                  key={item.path}
                  to={item.path}
                  end={item.path === '/'}
                  className={({ isActive }) =>
                    `mb-1 flex items-center gap-2 rounded-lg px-3 py-2.5 text-sm transition focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-white ${
                      isActive ? 'bg-grad-primary font-medium text-white shadow-pop' : 'text-navt hover:bg-white/5 hover:text-white'
                    }`
                  }
                >
                  <item.icon className="size-4 shrink-0" aria-hidden="true" />
                  {item.label}
                </NavLink>
              ))}
            </div>
          ))}
        </nav>
      </div>
    </div>
  )
}
