import { Suspense, useState } from 'react'
import { Outlet } from 'react-router-dom'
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

  return (
    <div className="min-h-screen">
      <Sidebar collapsed={collapsed} onToggle={toggle} />
      <MobileDrawer open={drawerOpen} onClose={() => setDrawerOpen(false)} />

      <main className={`p-4 pb-20 transition-[margin] md:p-8 ${collapsed ? 'md:ml-18' : 'md:ml-64'}`}>
        <TopBar onOpenMenu={() => setDrawerOpen(true)} />
        <Suspense fallback={<p className="p-6 text-mu">Loading…</p>}>
          <Outlet />
        </Suspense>
      </main>

      <BottomNav />
      <Assistant />
    </div>
  )
}
