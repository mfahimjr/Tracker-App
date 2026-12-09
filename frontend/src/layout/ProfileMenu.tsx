import { ChevronDown, LogOut, Settings, UserCircle } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useAuth } from '../auth/useAuth'
import { Avatar } from '../features/profile/Avatar'
import { useMe } from '../store/useMe'

// Req 4.7, 4.8 and phase 2 completion 26.3: photo or initials, name, Role, Profile, Settings and sign out.
export function ProfileMenu() {
  const { logout } = useAuth()
  const me = useMe()
  const [open, setOpen] = useState(false)
  const rootRef = useRef<HTMLDivElement>(null)
  const buttonRef = useRef<HTMLButtonElement>(null)

  useEffect(() => {
    if (!open) return
    const onPointer = (e: MouseEvent) => {
      if (!rootRef.current?.contains(e.target as Node)) setOpen(false)
    }
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        setOpen(false)
        buttonRef.current?.focus()
      }
    }
    document.addEventListener('mousedown', onPointer)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onPointer)
      document.removeEventListener('keydown', onKey)
    }
  }, [open])

  return (
    <div ref={rootRef} className="relative">
      <button
        ref={buttonRef}
        type="button"
        aria-haspopup="true"
        aria-expanded={open}
        onClick={() => setOpen((v) => !v)}
        className="flex items-center gap-2 rounded-full py-1 pr-2 pl-1 hover:bg-acs focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ac"
      >
        <Avatar name={me.name} photoUrl={me.photoUrl} />
        <span className="hidden text-left sm:block">
          <span className="block text-sm leading-tight font-medium">{me.name}</span>
          <span className="block text-xs leading-tight text-mu">{me.role}</span>
        </span>
        <ChevronDown className="size-4 text-mu" aria-hidden="true" />
      </button>
      {open && (
        <div role="group" aria-label="Profile menu" className="absolute right-0 z-30 mt-2 w-56 rounded-xl border border-bd bg-card p-1.5 shadow-pop">
          <div className="px-3 py-2">
            <p className="text-sm font-medium">{me.name}</p>
            <p className="text-xs text-mu">{me.role} · {me.email}</p>
          </div>
          {[
            { to: '/profile', label: 'Profile', icon: UserCircle },
            { to: '/settings', label: 'Settings', icon: Settings },
          ].map(({ to, label, icon: Icon }) => (
            <Link
              key={to}
              to={to}
              onClick={() => setOpen(false)}
              className="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm hover:bg-acs focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ac"
            >
              <Icon className="size-4" aria-hidden="true" />
              {label}
            </Link>
          ))}
          <button
            type="button"
            onClick={() => void logout()}
            className="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-sm text-danger hover:bg-acs focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ac"
          >
            <LogOut className="size-4" aria-hidden="true" />
            Sign out
          </button>
        </div>
      )}
    </div>
  )
}
