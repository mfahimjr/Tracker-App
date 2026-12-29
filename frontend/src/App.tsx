import { lazy, Suspense } from 'react'
import { Navigate, Route, Routes, useLocation } from 'react-router-dom'
import { useAuth } from './auth/useAuth'
import { AppShell } from './layout/AppShell'
import { LoginPage } from './pages/LoginPage'
import DashboardPage from './pages/DashboardPage'
import ProjectsPage from './pages/ProjectsPage'
import LeavePage from './pages/LeavePage'
import AttendancePage from './pages/AttendancePage'
import RelationsPage from './pages/RelationsPage'
import DirectoriesPage from './pages/DirectoriesPage'
import ProfilePage from './pages/ProfilePage'
import { useApplyAccountTheme } from './theme/useAccountTheme'

// Pages added in phase 2 completion load as lazy routes (26.5).
const ProjectDetailPage = lazy(() => import('./pages/ProjectDetailPage'))
const CalendarPage = lazy(() => import('./pages/CalendarPage'))
const NotificationsPage = lazy(() => import('./pages/NotificationsPage'))
const SettingsPage = lazy(() => import('./pages/SettingsPage'))
const BillingPage = lazy(() => import('./pages/BillingPage'))
const InvoicePage = lazy(() => import('./pages/InvoicePage'))
const MeetingsPage = lazy(() => import('./pages/MeetingsPage'))
const ForgotPasswordPage = lazy(() => import('./pages/guest/ForgotPasswordPage'))
const ResetPasswordPage = lazy(() => import('./pages/guest/ResetPasswordPage'))
const AcceptInvitationPage = lazy(() => import('./pages/guest/AcceptInvitationPage'))
const PaymentSimulatorPage = lazy(() => import('./pages/guest/PaymentSimulatorPage'))
const PaymentReturnPage = lazy(() => import('./pages/guest/PaymentReturnPage'))

const loading = <p className="p-6 text-mu">Loading…</p>

export default function App() {
  const { user, isLoading } = useAuth()
  const { pathname } = useLocation()
  useApplyAccountTheme()

  // Payment pages are for the invoice's client, signed in or not, and never show the app shell.
  if (pathname.startsWith('/pay/')) {
    return (
      <Suspense fallback={loading}>
        <Routes>
          <Route path="/pay/simulator/:bill" element={<PaymentSimulatorPage />} />
          <Route path="/pay/return" element={<PaymentReturnPage />} />
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </Suspense>
    )
  }

  if (isLoading) return loading

  if (!user) {
    return (
      <Suspense fallback={loading}>
        <Routes>
          <Route path="/login" element={<LoginPage />} />
          <Route path="/forgot-password" element={<ForgotPasswordPage />} />
          <Route path="/reset-password" element={<ResetPasswordPage />} />
          <Route path="/invitations/:token" element={<AcceptInvitationPage />} />
          <Route path="*" element={<Navigate to="/login" replace />} />
        </Routes>
      </Suspense>
    )
  }

  return (
    <Routes>
      <Route
        element={
          <AppShell />
        }
      >
        <Route index element={<DashboardPage />} />
        <Route path="/projects" element={<ProjectsPage />} />
        <Route path="/projects/:id" element={<ProjectDetailPage />} />
        <Route path="/calendar" element={<CalendarPage />} />
        <Route path="/meetings" element={<MeetingsPage />} />
        <Route path="/leave" element={<LeavePage />} />
        <Route path="/attendance" element={<AttendancePage />} />
        {/* Payroll was removed from the product; keep old links working. */}
        <Route path="/payroll" element={<Navigate to="/" replace />} />
        <Route path="/relations" element={<RelationsPage />} />
        {/* Billing is Admin and CEO only (spec 5.5). The server enforces this too. */}
        <Route path="/billing" element={user.role === 'Staff' ? <Navigate to="/" replace /> : <BillingPage />} />
        <Route path="/billing/invoices/:id" element={user.role === 'Staff' ? <Navigate to="/" replace /> : <InvoicePage />} />
        <Route path="/directories" element={<DirectoriesPage />} />
        <Route path="/notifications" element={<NotificationsPage />} />
        <Route path="/settings" element={<SettingsPage />} />
        <Route path="/profile" element={<ProfilePage />} />
      </Route>
      {/* Guest pages redirect a signed-in user to the Dashboard (phase 2 completion 25.11). */}
      <Route path="/login" element={<Navigate to="/" replace />} />
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
