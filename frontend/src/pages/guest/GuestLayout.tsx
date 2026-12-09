import { useState, type ReactNode } from 'react'

export const GUEST_INPUT =
  'mt-1.5 w-full rounded-lg border border-bd bg-card px-3 py-2.5 text-sm outline-none transition focus:border-ac focus:ring-4 focus:ring-ac/15'

export const GUEST_SUBMIT =
  'w-full cursor-pointer rounded-lg bg-ac px-4 py-2.5 font-medium text-white shadow-pop transition hover:brightness-110 disabled:opacity-60'

// The branding layout of the Login page, shared by the guest pages (phase 2 completion 25.1).
export function GuestLayout({ children }: { children: ReactNode }) {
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
        <div className="w-full max-w-sm">
          <div className="mb-8 flex items-center gap-2.5 md:hidden">
            <span className="grid size-9 place-items-center rounded-xl bg-linear-to-br from-indigo-500 to-violet-600 text-sm font-bold text-white">T</span>
            <span className="text-lg font-semibold tracking-tight">Tracker 2.0</span>
          </div>
          {children}
        </div>
      </div>
    </div>
  )
}

export function FieldError({ id, message }: { id: string; message?: string }) {
  if (!message) return null
  return (
    <p id={id} role="alert" className="mt-1 text-xs text-s2">
      {message}
    </p>
  )
}

export function GuestPassword({
  id,
  label,
  value,
  onChange,
  error,
  autoComplete = 'new-password',
}: {
  id: string
  label: string
  value: string
  onChange: (v: string) => void
  error?: string
  autoComplete?: string
}) {
  const [shown, setShown] = useState(false)
  return (
    <div className="mt-4">
      <label htmlFor={id} className="text-sm font-medium">{label}</label>
      <div className="relative">
        <input
          id={id}
          type={shown ? 'text' : 'password'}
          autoComplete={autoComplete}
          value={value}
          onChange={(e) => onChange(e.target.value)}
          aria-invalid={!!error}
          aria-describedby={error ? `${id}-error` : undefined}
          className={`${GUEST_INPUT} pr-16`}
        />
        <button
          type="button"
          onClick={() => setShown((v) => !v)}
          aria-pressed={shown}
          aria-label={shown ? `Hide ${label.toLowerCase()}` : `Show ${label.toLowerCase()}`}
          className="absolute inset-y-0 right-0 mt-1.5 cursor-pointer px-3 text-xs font-medium text-mu hover:text-ac"
        >
          {shown ? 'Hide' : 'Show'}
        </button>
      </div>
      <FieldError id={`${id}-error`} message={error} />
    </div>
  )
}

export function ErrorBanner({ children }: { children: ReactNode }) {
  return (
    <p role="alert" className="mb-4 rounded-lg bg-s2/10 px-3 py-2 text-sm text-s2">
      {children}
    </p>
  )
}
