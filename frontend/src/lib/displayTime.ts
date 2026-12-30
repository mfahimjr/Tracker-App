// Reminder times are entered and shown as Malaysian wall-clock time, whatever the browser's
// timezone (phase 2 completion 8.6, 8.7). Malaysia is UTC+8 with no daylight saving, so the
// conversion is a fixed offset and every local minute maps to exactly one UTC instant.

const OFFSET_MS = 8 * 60 * 60 * 1000

const pad = (n: number) => String(n).padStart(2, '0')

// UTC ISO instant -> 'YYYY-MM-DDTHH:mm' in the display timezone (the datetime-local input format).
export function toDisplayLocal(utcIso: string): string {
  const d = new Date(new Date(utcIso).getTime() + OFFSET_MS)
  return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}T${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}`
}

// 'YYYY-MM-DDTHH:mm' in the display timezone -> UTC ISO instant ending in Z.
export function fromDisplayLocal(local: string): string {
  const [date, time] = local.split('T')
  const [y, m, d] = date.split('-').map(Number)
  const [hh, mm] = time.split(':').map(Number)
  return new Date(Date.UTC(y, m - 1, d, hh, mm) - OFFSET_MS).toISOString().replace('.000Z', 'Z')
}

// "9 Dec 2026, 9:30 am" in the display timezone.
export function fmtDisplayDateTime(utcIso: string): string {
  return new Date(utcIso).toLocaleString('en-GB', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    timeZone: 'Asia/Kuala_Lumpur',
  })
}

// "5 min ago", "3 h ago", or the date for older items.
export function fmtRelative(utcIso: string, now: number = Date.now()): string {
  const mins = Math.round((now - new Date(utcIso).getTime()) / 60000)
  if (mins < 1) return 'just now'
  if (mins < 60) return `${mins} min ago`
  if (mins < 24 * 60) return `${Math.round(mins / 60)} h ago`
  return fmtDisplayDateTime(utcIso)
}
