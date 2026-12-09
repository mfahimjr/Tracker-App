// One labelled progress indicator. Lifecycle and task progress each get their own bar (spec 10.6).
export function ProgressBar({ label, value, detail, tone }: { label: string; value: number; detail: string; tone: 'primary' | 'success' }) {
  const pct = Math.round(Math.min(1, Math.max(0, value)) * 100)
  return (
    <div>
      <div className="mb-1 flex justify-between text-xs text-mu">
        <span>{label}</span>
        <span>{detail}</span>
      </div>
      <div
        role="progressbar"
        aria-label={label}
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={pct}
        className="h-2.5 overflow-hidden rounded-full bg-s4"
      >
        <div className={`h-full ${tone === 'primary' ? 'bg-grad-primary' : 'bg-grad-success'}`} style={{ width: `${pct}%` }} />
      </div>
    </div>
  )
}
