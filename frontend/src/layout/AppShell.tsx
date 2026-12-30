import { Suspense, useState } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import { ErrorBoundary } from '../components/ErrorBoundary'
import { Assistant } from '../components/Assistant'
import { BottomNav } from './BottomNav'
import { MobileDrawer } from './MobileDrawer'
import { Sidebar } from './Sidebar'
import { TopBar } from './TopBar'
import { useSidebarCollapsed } from './useSidebarCollapsed'

// The feedback provider is mounted above the router in main.tsx, so pages here can call useFeedback.
export function AppShell() {
  const { collapsed, toggle } = useSidebarCollapsed()
  const [drawerOpen, setDrawerOpen] = useState(false)
  const { pathname } = useLocation()

  return (
    <div className="min-h-screen">
      <Sidebar collapsed={collapsed} onToggle={toggle} />
      <MobileDrawer open={drawerOpen} onClose={() => setDrawerOpen(false)} />

      <main className={`p-4 pb-20 transition-[margin] md:p-8 ${collapsed ? 'md:ml-18' : 'md:ml-64'}`}>
        <TopBar onOpenMenu={() => setDrawerOpen(true)} />
        {/* A crashing page shows an error here; the menu keeps working and navigating away recovers. */}
        <ErrorBoundary key={pathname}>
          <Suspense fallback={<p className="p-6 text-mu">Loading…</p>}>
            <Outlet />
          </Suspense>
        </ErrorBoundary>
      </main>

      <BottomNav />
      <Assistant />
    </div>
  )
}
