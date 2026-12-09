import { useState, type FormEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useLocation } from 'react-router-dom'
import { useAuth } from '../auth/useAuth'
import { ApiError } from '../api/client'
import { getAppConfig } from '../api/appConfig'
import type { Role } from '../api/auth'

const INPUT =
  'mt-1.5 w-full rounded-lg border border-bd bg-card px-3 py-2.5 text-sm outline-none transition focus:border-ac focus:ring-4 focus:ring-ac/15'
const ROLES: Role[] = ['CEO', 'Admin', 'Staff']

type FieldErrors = { email?: string; password?: string }

function FieldError({ id, message }: { id: string; message?: string }) {
  if (!message) return null
  return (
    <p id={id} role="alert" className="mt-1 text-xs text-s2">
      {message}
    </p>
  )
}

export function LoginPage() {
  const { login, demoLogin } = useAuth()
  // Shown after a password reset (phase 2 completion 25.5).
  const notice = (useLocation().state as { notice?: string } | null)?.notice
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [remember, setRemember] = useState(false)
  const [showPassword, setShowPassword] = useState(false)
  const [fieldErrors, setFieldErrors] = useState<FieldErrors>({})
  const [error, setError] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)

  // Demo buttons show only when the backend says it runs locally (spec 5.7, 5.8).
  const config = useQuery({ queryKey: ['app-config'], queryFn: getAppConfig, retry: false })
  const demoEnabled = config.data?.demo_logins === true

  function handleError(err: unknown) {
    if (err instanceof ApiError && err.status === 422) {
      setFieldErrors({ email: err.errors.email?.[0], password: err.errors.password?.[0] })
      if (!err.errors.email && !err.errors.password) setError(err.message)
    } else {
      setError('Could not sign in. Try again.')
    }
  }

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    const errors: FieldErrors = {}
    if (!email.trim()) errors.email = 'Email is required.'
    if (!password) errors.password = 'Password is required.'
    setFieldErrors(errors)
    // Required-field check happens before any API call (spec 5.6).
    if (errors.email || errors.password) return

    setSubmitting(true)
    try {
      await login({ email: email.trim(), password, remember })
    } catch (err) {
      handleError(err)
    } finally {
      setSubmitting(false)
    }
  }

  async function onDemo(role: Role) {
    setError(null)
    setFieldErrors({})
    setSubmitting(true)
    try {
      await demoLogin(role)
    } catch (err) {
      handleError(err)
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <div className="grid min-h-screen md:grid-cols-[1.1fr_1fr]">
      <aside className="relative hidden overflow-hidden bg-linear-to-br from-indigo-600 via-violet-600 to-fuchsia-600 p-12 text-white md:flex md:flex-col md:justify-between">
        <div className="absolute -top-24 -right-24 size-96 rounded-full bg-white/10 blur-2xl" />
        <div className="absolute -bottom-32 -left-16 size-96 rounded-full bg-black/10 blur-2xl" />
        <div className="relative flex items-center gap-2.5">
          <span className="grid size-10 place-items-center rounded-xl bg-white/20 text-base font-bold backdrop-blur">T</span>
          <span className="text-xl font-semibold tracking-tight">Tracker 2.0</span>
        </div>
        <div className="relative max-w-md">
          <h1 className="text-4xl leading-tight font-bold tracking-tight">Plan smarter. Track better. Deliver more.</h1>
        </div>
        <p className="relative text-sm text-white/70">Pepper Labs Sdn Bhd</p>
      </aside>

      <div className="flex items-center justify-center p-6">
        <form onSubmit={onSubmit} noValidate className="w-full max-w-sm">
          <div className="mb-8 flex items-center gap-2.5 md:hidden">
            <span className="grid size-9 place-items-center rounded-xl bg-linear-to-br from-indigo-500 to-violet-600 text-sm font-bold text-white">
              T
            </span>
            <span className="text-lg font-semibold tracking-tight">Tracker 2.0</span>
          </div>
          <h2 className="text-2xl font-bold tracking-tight">Welcome back</h2>
          <p className="mt-1 mb-7 text-sm text-mu">Sign in with your work email.</p>
          {notice && (
            <p role="status" className="mb-5 rounded-lg bg-acs px-3 py-2 text-sm">
              {notice}
            </p>
          )}

          <label htmlFor="email" className="text-sm font-medium">Email</label>
          <input
            id="email"
            type="email"
            autoComplete="username"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            aria-invalid={!!fieldErrors.email}
            aria-describedby={fieldErrors.email ? 'email-error' : undefined}
            className={INPUT}
          />
          <FieldError id="email-error" message={fieldErrors.email} />

          <div className="mt-4 flex items-baseline justify-between">
            <label htmlFor="password" className="block text-sm font-medium">Password</label>
            <Link to="/forgot-password" className="text-xs font-medium text-ac hover:underline">Forgot password?</Link>
          </div>
          <div className="relative">
            <input
              id="password"
              type={showPassword ? 'text' : 'password'}
              autoComplete="current-password"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              aria-invalid={!!fieldErrors.password}
              aria-describedby={fieldErrors.password ? 'password-error' : undefined}
              className={`${INPUT} pr-16`}
            />
            <button
              type="button"
              onClick={() => setShowPassword((v) => !v)}
              aria-pressed={showPassword}
              className="absolute inset-y-0 right-0 mt-1.5 cursor-pointer px-3 text-xs font-medium text-mu hover:text-ac"
            >
              {showPassword ? 'Hide' : 'Show'}
            </button>
          </div>
          <FieldError id="password-error" message={fieldErrors.password} />

          <label className="mt-4 mb-4 flex cursor-pointer items-center gap-2 text-sm">
            <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} />
            Remember me
          </label>

          {error && (
            <p role="alert" className="mb-4 rounded-lg bg-s2/10 px-3 py-2 text-sm text-s2">
              {error}
            </p>
          )}

          <button
            type="submit"
            disabled={submitting}
            className="w-full cursor-pointer rounded-lg bg-ac px-4 py-2.5 font-medium text-white shadow-pop transition hover:brightness-110 disabled:opacity-60"
          >
            {submitting ? 'Signing in…' : 'Sign in'}
          </button>

          {demoEnabled && (
            <div className="mt-6 border-t border-bd pt-4">
              <p className="mb-2 text-center text-xs text-mu">Demo sign-in (local only)</p>
              <div className="grid grid-cols-3 gap-2">
                {ROLES.map((role) => (
                  <button
                    key={role}
                    type="button"
                    disabled={submitting}
                    onClick={() => onDemo(role)}
                    className="cursor-pointer rounded-lg border border-bd px-3 py-2 text-sm font-medium transition hover:border-ac hover:text-ac disabled:opacity-60"
                  >
                    {role}
                  </button>
                ))}
              </div>
            </div>
          )}
        </form>
      </div>
    </div>
  )
}
