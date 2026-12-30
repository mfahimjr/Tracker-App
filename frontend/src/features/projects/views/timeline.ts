import type { Project } from '../../../store/types'

const DAY = 86_400_000
const MAX_MONTHS = 36

const dayNumber = (iso: string) => {
  const [y, m, d] = iso.split('-').map(Number)
  return Date.UTC(y, m - 1, d) / DAY
}

const monthStart = (day: number) => {
  const d = new Date(day * DAY)
  return Date.UTC(d.getUTCFullYear(), d.getUTCMonth(), 1) / DAY
}

const addMonths = (day: number, n: number) => {
  const d = new Date(day * DAY)
  return Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + n, 1) / DAY
}

export interface TimelineBar {
  project: Project
  // Percent of the scale width.
  left: number
  width: number
}

export interface TimelineLayout {
  months: { label: string; left: number; width: number }[]
  bars: TimelineBar[]
  noDeadline: Project[]
  // Percent position of today, or null when it falls outside the scale.
  todayAt: number | null
}

// Month scale from the earliest start to the latest deadline, always including today.
// A project without a deadline gets no bar (spec 1.6). A missing start draws a one day bar.
export function timelineLayout(projects: Project[], today: string): TimelineLayout {
  const withDeadline = projects.filter((p) => p.deadline)
  const noDeadline = projects.filter((p) => !p.deadline)
  const days = [dayNumber(today)]
  for (const p of withDeadline) {
    days.push(dayNumber(p.deadline!))
    if (p.start) days.push(dayNumber(p.start))
  }
  const first = monthStart(Math.min(...days))
  let end = addMonths(Math.max(...days), 1)
  if ((end - first) / 28 > MAX_MONTHS) end = addMonths(first, MAX_MONTHS)
  const span = end - first
  const pct = (day: number) => ((Math.min(Math.max(day, first), end) - first) / span) * 100

  const months: TimelineLayout['months'] = []
  for (let m = first; m < end; m = addMonths(m, 1)) {
    const next = addMonths(m, 1)
    const d = new Date(m * DAY)
    months.push({
      label: d.toLocaleDateString('en-GB', { month: 'short', year: '2-digit', timeZone: 'UTC' }),
      left: pct(m),
      width: pct(next) - pct(m),
    })
  }

  const bars = withDeadline.map((p) => {
    const to = dayNumber(p.deadline!)
    const from = p.start ? Math.min(dayNumber(p.start), to) : to
    const left = pct(from)
    // At least a sliver, so a one day project can still be seen and focused.
    const width = Math.max(pct(to + 1) - left, 0.8)
    return { project: p, left, width }
  })
  const t = dayNumber(today)
  return { months, bars, noDeadline, todayAt: t >= first && t < end ? pct(t) : null }
}