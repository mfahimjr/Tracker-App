import { useEffect, type ButtonHTMLAttributes, type ReactNode } from 'react'

export function Card({ className = '', children }: { className?: string; children: ReactNode }) {
  return (
    <div className={`mb-4 rounded-2xl border border-bd bg-card p-5 shadow-card ${className}`}>{children}</div>
  )
}

type Variant = 'primary' | 'default' | 'ghost' | 'danger'

const VARIANTS: Record<Variant, string> = {
  primary: 'border-transparent bg-grad-primary text-white shadow-pop hover:brightness-110',
  default: 'border-bd bg-card text-tx shadow-card hover:bg-acs',
  ghost: 'border-transparent bg-transparent px-1.5 py-0.5 text-ac hover:underline',
  danger: 'border-transparent bg-transparent px-1.5 py-0.5 text-danger hover:underline',
}

export function Button({
  variant = 'default',
  className = '',
  ...props
}: ButtonHTMLAttributes<HTMLButtonElement> & { variant?: Variant }) {
  return (
    <button
      type="button"
      {...props}
      className={`cursor-pointer rounded-lg border px-3.5 py-2 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ac disabled:cursor-not-allowed disabled:opacity-60 ${VARIANTS[variant]} ${className}`}
    />
  )
}

export function Tag({ color, children }: { color: string; children: ReactNode }) {
  return (
    <span className="inline-block rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap text-white" style={{ background: color }}>
      {children}
    </span>
  )
}

type Tone = 'success' | 'warning' | 'danger' | 'info' | 'neutral' | 'primary'

const TONES: Record<Tone, string> = {
  success: 'bg-success/15 text-success',
  warning: 'bg-warning/15 text-warning',
  danger: 'bg-danger/15 text-danger',
  info: 'bg-info/15 text-info',
  neutral: 'bg-s4 text-mu',
  primary: 'bg-acs text-ac',
}

// Status badge. Colour is never the only signal (spec 2.5): pass an icon and keep the label text.
export function Badge({ tone = 'neutral', icon, children }: { tone?: Tone; icon?: ReactNode; children: ReactNode }) {
  return (
    <span className={`inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap ${TONES[tone]}`}>
      {icon && <span aria-hidden="true" className="inline-flex">{icon}</span>}
      {children}
    </span>
  )
}

export function Skeleton({ className = '' }: { className?: string }) {
  return <div aria-hidden="true" className={`animate-pulse rounded-lg bg-s4 ${className}`} />
}

export function EmptyState({ title, message, action }: { title: string; message?: string; action?: ReactNode }) {
  return (
    <div className="flex flex-col items-center gap-2 rounded-2xl border border-dashed border-bd px-6 py-10 text-center">
      <h3 className="text-base font-semibold">{title}</h3>
      {message && <p className="max-w-sm text-sm text-mu">{message}</p>}
      {action && <div className="mt-2">{action}</div>}
    </div>
  )
}

export function ErrorState({
  title = 'Something went wrong',
  message,
  onRetry,
}: {
  title?: string
  message?: string
  onRetry?: () => void
}) {
  return (
    <div role="alert" className="flex flex-col items-center gap-2 rounded-2xl border border-danger/40 bg-danger/5 px-6 py-10 text-center">
      <h3 className="text-base font-semibold text-danger">{title}</h3>
      {message && <p className="max-w-sm text-sm text-mu">{message}</p>}
      {onRetry && (
        <Button className="mt-2" onClick={onRetry}>
          Try again
        </Button>
      )}
    </div>
  )
}

export function Stat({
  label,
  value,
  small = false,
  accent = 'var(--ac)',
}: {
  label: string
  value: ReactNode
  small?: boolean
  accent?: string
}) {
  return (
    <Card className="!mb-0 relative overflow-hidden">
      <span className="absolute inset-x-0 top-0 h-1" style={{ background: accent }} />
      <div className="text-xs font-medium tracking-wide text-mu uppercase">{label}</div>
      <div className={small ? 'mt-1.5 text-lg font-semibold' : 'mt-1.5 text-3xl font-bold tracking-tight'}>{value}</div>
    </Card>
  )
}

export function Legend({ items }: { items: { color: string; label: string }[] }) {
  return (
    <div className="mt-3 flex flex-wrap gap-3.5 text-xs text-mu">
      {items.map((item) => (
        <span key={item.label} className="flex items-center gap-1.5">
          <i className="inline-block size-2.5 rounded-full" style={{ background: item.color }} />
          {item.label}
        </span>
      ))}
    </div>
  )
}

// `wide` gives room for a side panel next to the main content (e.g. leave history, spec 14.15).
export function Modal({ title, onClose, children, wide = false }: { title: string; onClose: () => void; children: ReactNode; wide?: boolean }) {
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose()
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [onClose])

  return (
    <div className="fixed inset-0 z-40 flex items-center justify-center bg-nav/60 p-3 backdrop-blur-sm" onClick={onClose}>
      <div
        role="dialog"
        aria-modal="true"
        aria-label={title}
        className={`max-h-[92vh] w-full ${wide ? 'max-w-3xl' : 'max-w-lg'} overflow-auto rounded-2xl border border-bd bg-card p-6 shadow-pop`}
        onClick={(e) => e.stopPropagation()}
      >
        <h2 className="mb-4 text-xl font-semibold tracking-tight">{title}</h2>
        {children}
      </div>
    </div>
  )
}

// Table wrapper that scrolls sideways on phones instead of breaking the layout.
export function TableScroll({ children }: { children: ReactNode }) {
  return <div className="-mx-5 overflow-x-auto px-5">{children}</div>
}

export const th = 'px-2.5 py-3 text-left text-[11px] font-semibold tracking-wider text-mu uppercase'
export const td = 'border-t border-bd px-2.5 py-3 align-middle'
