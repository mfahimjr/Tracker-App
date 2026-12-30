import { Menu } from 'lucide-react'
import { useCallback, useState } from 'react'
import { useLocation } from 'react-router-dom'
import { Breadcrumbs } from './Breadcrumbs'
import { useCommandPaletteShortcut } from '../hooks/useCommandPaletteShortcut'
import { CommandPalette, SearchButton } from './CommandPalette'
import { DemoBadge } from './DemoBadge'
import { NotificationBell } from './NotificationBell'
import { pageInfo } from './pageInfo'
import { ProfileMenu } from './ProfileMenu'
import { QuickCreateMenu } from './QuickCreateMenu'
import { ThemeSwitcher } from './ThemeSwitcher'

interface TopBarProps {
  // Shown below 768px; task 10.3 wires it to the drawer.
  onOpenMenu?: () => void
}

// Phase 2 completion 26.2: demo label, search, New, bell, theme and profile menu.
export function TopBar({ onOpenMenu }: TopBarProps) {
  const { pathname } = useLocation()
  const { title } = pageInfo(pathname)
  const [paletteOpen, setPaletteOpen] = useState(false)
  const openPalette = useCallback(() => setPaletteOpen(true), [])
  useCommandPaletteShortcut(openPalette)

  return (
    <header className="sticky top-0 z-10 -mx-4 mb-6 flex flex-wrap items-center justify-between gap-3 border-b border-bd bg-bg/80 px-4 py-3.5 backdrop-blur md:-mx-8 md:px-8">
      <div className="flex min-w-0 items-center gap-3">
        {onOpenMenu && (
          <button
            type="button"
            onClick={onOpenMenu}
            aria-label="Open navigation menu"
            className="grid size-9 place-items-center rounded-lg border border-bd bg-card md:hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ac"
          >
            <Menu className="size-5" aria-hidden="true" />
          </button>
        )}
        <div className="min-w-0">
          <Breadcrumbs />
          <h2 className="truncate text-xl font-semibold tracking-tight">{title}</h2>
        </div>
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <DemoBadge />
        <SearchButton onOpen={openPalette} />
        <QuickCreateMenu />
        <NotificationBell />
        <div className="max-sm:hidden">
          <ThemeSwitcher />
        </div>
        <ProfileMenu />
      </div>
      {paletteOpen && <CommandPalette onClose={() => setPaletteOpen(false)} />}
    </header>
  )
}
