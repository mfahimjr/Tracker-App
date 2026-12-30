import { useEffect, useState, type ReactNode } from 'react'
import { useSearchParams } from 'react-router-dom'
import { AlertTriangle, CheckCircle2, Download, MapPinOff, ShieldQuestion, SignalLow } from 'lucide-react'
import { Badge, Button, Card, ErrorState, Skeleton, Stat, Tag, TableScroll, td, th } from '../components/ui'
import { FormDialog } from '../components/FormDialog'
import { VERIFICATIONS, attendanceApi, type AttendanceDto, type Verification } from '../api/attendance'
import { GOOGLE_MAPS_RE, PLACES, PLACE_LABEL, type PlaceKey } from '../lib/constants'
import { DISPLAY_TZ, addDays, fmtDate, fmtDuration, fmtIsoTime, isoDay, today } from '../lib/format'
import { useMe } from '../store/useMe'
import { useFeedback } from '../feedback/useFeedback'
import { AlertBanner } from '../features/alerts/AlertBanner'
import { WorkLocationsPanel } from '../features/attendance/WorkLocationsPanel'
import { useAttendance, useAttendanceSummary, useClockIn, useClockOut, useRetryGeocode, useReviewAttendance, useWorkLocations } from '../hooks/useAttendance'

const PLACE_COLOR: Record<PlaceKey, string> = { WFO: 'var(--ac)', WFH: 'var(--s0)', OnSite: 'var(--s1)' }

// Status text always sits beside the icon, so colour is never the only signal.
const VERIFY_META: Record<Verification, { tone: 'success' | 'warning' | 'danger' | 'neutral'; icon: ReactNode }> = {
  Verified: { tone: 'success', icon: <CheckCircle2 className="size-3" /> },
  'Outside configured area': { tone: 'danger', icon: <AlertTriangle className="size-3" /> },
  'Low GPS accuracy': { tone: 'warning', icon: <SignalLow className="size-3" /> },
  'Location unavailable': { tone: 'neutral', icon: <MapPinOff className="size-3" /> },
  'Manual review required': { tone: 'warning', icon: <ShieldQuestion className="size-3" /> },
}

function VerifyBadge({ value }: { value: Verification }) {
  return <Badge tone={VERIFY_META[value].tone} icon={VERIFY_META[value].icon}>{value}</Badge>
}

type Fix = { latitude: number; longitude: number; accuracy: number } | null

// One reading when the person clocks in. Null when permission is refused or no fix arrives,
// which the server records as Location unavailable. Nothing is tracked afterwards.
function currentPosition(): Promise<Fix> {
  return new Promise((resolve) => {
    if (!navigator.geolocation) return resolve(null)
    navigator.geolocation.getCurrentPosition(
      (p) => resolve({ latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy: Math.round(p.coords.accuracy) }),
      () => resolve(null),
      { timeout: 8000, enableHighAccuracy: true, maximumAge: 0 },
    )
  })
}

const durationOf = (r: AttendanceDto, now: number) =>
  r.duration_seconds !== null ? r.duration_seconds * 1000 : now - new Date(r.clock_in_at).getTime()

export default function AttendancePage() {
  const [urlParams] = useSearchParams()
  const me = useMe()
  const { toast } = useFeedback()
  const [place, setPlace] = useState<PlaceKey>('WFO')
  const [siteId, setSiteId] = useState('')
  const [mapLink, setMapLink] = useState('')
  const [locating, setLocating] = useState(false)
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [reviewing, setReviewing] = useState<AttendanceDto | null>(null)
  const [filters, setFilters] = useState({ from: addDays(today(), -13), to: today(), verification: '' as Verification | '', needs_review: urlParams.has('review') })
  const [page, setPage] = useState(1)
  // Ticks every second for the clock face and running durations, without reading the clock during render.
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => {
    const timer = window.setInterval(() => setNow(Date.now()), 1000)
    return () => window.clearInterval(timer)
  }, [])

  const summary = useAttendanceSummary()
  const locations = useWorkLocations()
  const params = { ...filters, verification: filters.verification || undefined, page, per_page: 20 }
  const history = useAttendance(params)
  const clockIn = useClockIn()
  const clockOut = useClockOut()
  const review = useReviewAttendance()
  const retryGeocode = useRetryGeocode()

  const active = summary.data?.active ?? null
  const team = summary.data?.team ?? null
  const rows = history.data?.data ?? []
  const meta = history.data?.meta
  const shown = rows.find((r) => r.id === selectedId) ?? active ?? rows[0]
  // tracker-2-phase4-integrations 5.2: the state of the chosen site, or of the nearest office by default.
  const chosen = (locations.data ?? []).find((l) => String(l.id) === siteId)
    ?? (place === 'WFO' ? (locations.data ?? []).find((l) => l.is_office && l.state) : undefined)
  const sites = (locations.data ?? []).filter((l) => (place === 'WFO' ? l.is_office : place === 'OnSite' ? !l.is_office : false))
  // today_seconds is as of the fetch; an open shift keeps counting from then.
  const todayMs = (summary.data?.today_seconds ?? 0) * 1000 + (active ? Math.max(0, now - summary.dataUpdatedAt) : 0)

  async function startShift() {
    const link = mapLink.trim()
    if (place === 'OnSite' && !link) return toast('Paste the Google Maps link of your on-site location.')
    if (link && !GOOGLE_MAPS_RE.test(link)) return toast('Enter a valid Google Maps link, for example https://maps.app.goo.gl/...')

    setLocating(true)
    const fix = await currentPosition()
    setLocating(false)
    clockIn.mutate(
      { place, work_location_id: siteId ? Number(siteId) : null, map_link: link || null, ...(fix ?? {}) },
      {
        onSuccess: (record) => {
          setSelectedId(record.id)
          setMapLink('')
          toast(record.verification === 'Verified' ? 'Clocked in. Location verified.' : `Clocked in. ${record.verification}: a manager will review it.`)
        },
      },
    )
  }

  const setFilter = (patch: Partial<typeof filters>) => {
    setFilters((f) => ({ ...f, ...patch }))
    setPage(1)
  }

  const clock = new Date(now)

  return (
    <>
      <div className="mb-4 grid grid-cols-2 gap-3.5 lg:grid-cols-4">
        <Stat label="Status" value={summary.isPending ? <Skeleton className="h-6 w-24" /> : active ? 'Clocked in' : 'Clocked out'} small />
        <Stat label="Working place" value={active ? PLACE_LABEL[active.place] : '-'} small />
        <Stat label="Hours today" value={fmtDuration(Math.max(0, todayMs))} small />
        {team ? (
          <Stat
            label="Team attendance today"
            small
            accent="var(--s0)"
            value={
              <span>
                {team.attendance_rate ?? '-'}%{' '}
                <span className="text-sm font-normal text-mu">{team.present} present · {team.on_leave} on leave · {team.needs_review} to review</span>
              </span>
            }
          />
        ) : (
          <Stat label="Verification" small value={active ? <VerifyBadge value={active.verification} /> : '-'} />
        )}
      </div>

      <div className="grid grid-cols-1 items-start gap-4.5 xl:grid-cols-[minmax(0,2fr)_minmax(260px,1fr)]">
        <div>
          <Card>
            <div className="mb-4 flex flex-wrap items-end justify-between gap-2">
              <div>
                <div className="text-4xl font-bold tracking-tight tabular-nums">
                  {clock.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone: DISPLAY_TZ })}
                </div>
                <div className="text-sm text-mu">
                  {clock.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: DISPLAY_TZ })} · Malaysia time
                </div>
              </div>
            </div>
            {summary.isError ? (
              <ErrorState title="Could not load your attendance" onRetry={() => summary.refetch()} />
            ) : active ? (
              <>
                <p className="mb-1">
                  Clocked in at <b>{fmtIsoTime(active.clock_in_at)}</b> · {PLACE_LABEL[active.place]}
                  {active.site && <> · {active.site}</>}
                </p>
                <p className="mb-3 flex flex-wrap items-center gap-2 text-sm">
                  Elapsed <b className="tabular-nums">{fmtDuration(durationOf(active, now))}</b> <VerifyBadge value={active.verification} />
                </p>
                <Button variant="primary" className="min-h-12 w-full sm:w-auto sm:px-8" disabled={clockOut.isPending} onClick={() => clockOut.mutate(undefined)}>
                  Clock out
                </Button>
              </>
            ) : (
              <div className="flex flex-col gap-2">
                <AlertBanner state={chosen?.state} />
                <label className="text-xs font-medium text-mu" htmlFor="place">Working place</label>
                <select
                  id="place"
                  value={place}
                  onChange={(e) => { setPlace(e.target.value as PlaceKey); setSiteId('') }}
                  className="rounded-md border border-bd bg-card px-2.5 py-2"
                >
                  {PLACES.map((p) => <option key={p.key} value={p.key}>{p.label}</option>)}
                </select>
                {place !== 'WFH' && (
                  <>
                    <label className="text-xs font-medium text-mu" htmlFor="site">{place === 'WFO' ? 'Office' : 'Configured client site (optional)'}</label>
                    <select id="site" value={siteId} onChange={(e) => setSiteId(e.target.value)} className="rounded-md border border-bd bg-card px-2.5 py-2">
                      <option value="">{place === 'WFO' ? 'Nearest office' : 'Not listed: use the map link'}</option>
                      {sites.map((s) => <option key={s.id} value={s.id}>{s.name} ({s.radius_m} m radius)</option>)}
                    </select>
                  </>
                )}
                <label className="text-xs font-medium text-mu" htmlFor="maplink">Location (Google Maps link)</label>
                <input
                  id="maplink"
                  placeholder="https://maps.app.goo.gl/..."
                  value={mapLink}
                  onChange={(e) => setMapLink(e.target.value)}
                  className="rounded-md border border-bd bg-card px-2.5 py-2"
                />
                <p className="text-xs text-mu">Required for On site. Optional for Office and Home.</p>
                <Button variant="primary" className="min-h-12 w-full sm:w-auto sm:px-8" disabled={locating || clockIn.isPending} onClick={() => void startShift()}>
                  {locating ? 'Getting your location…' : 'Clock in'}
                </Button>
                <p className="text-xs text-mu">
                  Your browser asks for location once, when you clock in. The server records the time and checks the distance
                  from the site. If location is blocked the record is marked Location unavailable for review. Location is not tracked afterwards.
                </p>
              </div>
            )}
          </Card>

          <Card>
            <div className="mb-3 flex flex-wrap items-end justify-between gap-2">
              <h3 className="text-sm font-semibold">{me.isManager ? 'Team attendance' : 'My attendance history'}</h3>
              <a
                href={attendanceApi.exportUrl(params)}
                download
                className="inline-flex items-center gap-1.5 rounded-lg border border-bd bg-card px-3 py-1.5 text-sm font-medium shadow-card hover:bg-acs"
              >
                <Download className="size-4" aria-hidden="true" /> Export CSV
              </a>
            </div>
            <div className="mb-3 flex flex-wrap items-center gap-2 text-sm">
              <label className="flex items-center gap-1">From
                <input type="date" value={filters.from} onChange={(e) => setFilter({ from: e.target.value })} className="rounded-md border border-bd bg-card px-2 py-1" />
              </label>
              <label className="flex items-center gap-1">To
                <input type="date" value={filters.to} onChange={(e) => setFilter({ to: e.target.value })} className="rounded-md border border-bd bg-card px-2 py-1" />
              </label>
              <select
                aria-label="Filter by verification"
                value={filters.verification}
                onChange={(e) => setFilter({ verification: e.target.value as Verification | '' })}
                className="rounded-md border border-bd bg-card px-2 py-1"
              >
                <option value="">All verification statuses</option>
                {VERIFICATIONS.map((v) => <option key={v}>{v}</option>)}
              </select>
              {me.isManager && (
                <label className="flex items-center gap-1.5">
                  <input type="checkbox" checked={filters.needs_review} onChange={(e) => setFilter({ needs_review: e.target.checked })} />
                  Needs review only
                </label>
              )}
            </div>
            {history.isError ? (
              <ErrorState title="Could not load attendance" onRetry={() => history.refetch()} />
            ) : (
              <TableScroll>
                <table className="w-full min-w-200 border-collapse">
                  <thead>
                    <tr>
                      {[...(me.isManager ? ['Employee'] : []), 'Date', 'Place', 'In', 'Out', 'Duration', 'GPS', 'Verification', ''].map((h, i) => (
                        <th key={i} className={th}>{h}</th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {history.isPending && <tr><td colSpan={9} className="py-3"><Skeleton className="h-5 w-full" /></td></tr>}
                    {history.data && rows.length === 0 && (
                      <tr><td colSpan={9} className="py-3 text-mu">No attendance in this period.</td></tr>
                    )}
                    {rows.map((a) => (
                      <tr key={a.id} className={a.id === shown?.id ? 'bg-acs/40' : undefined}>
                        {me.isManager && <td className={td}>{a.employee?.name}</td>}
                        <td className={td + ' whitespace-nowrap'}>{fmtDate(isoDay(a.clock_in_at))}</td>
                        <td className={td}>
                          <Tag color={PLACE_COLOR[a.place]}>{PLACE_LABEL[a.place]}</Tag>
                          {a.site && <div className="mt-0.5 text-xs text-mu">{a.site}</div>}
                          {a.address && <div className="mt-0.5 max-w-56 truncate text-xs text-mu" title={a.address}>{a.address}</div>}
                        </td>
                        <td className={td}>{fmtIsoTime(a.clock_in_at)}</td>
                        <td className={td}>{a.clock_out_at ? fmtIsoTime(a.clock_out_at) : <Tag color="var(--s0)">Active</Tag>}</td>
                        <td className={td + ' tabular-nums'}>{fmtDuration(durationOf(a, now))}</td>
                        <td className={td + ' text-xs text-mu'}>{a.accuracy_m !== null ? `±${a.accuracy_m} m` : '-'}</td>
                        <td className={td}>
                          <VerifyBadge value={a.verification} />
                          {a.review && <div className="mt-0.5 text-xs text-mu">Reviewed by {a.review.by}</div>}
                        </td>
                        <td className={td + ' whitespace-nowrap'}>
                          <Button variant="ghost" onClick={() => setSelectedId(a.id)}>Map</Button>
                          {me.isManager && a.verification !== 'Verified' && !a.review && (
                            <Button variant="ghost" onClick={() => setReviewing(a)}>Review</Button>
                          )}
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </TableScroll>
            )}
            {meta && meta.last_page > 1 && (
              <div className="mt-3 flex items-center justify-end gap-2 text-sm">
                <Button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
                <span className="text-mu">Page {meta.current_page} of {meta.last_page}</span>
                <Button disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
              </div>
            )}
          </Card>
        </div>

        <Card>
          <h3 className="mb-2 text-sm font-semibold">Location</h3>
          {shown ? (
            <>
              <MapPreview flagged={shown.verification !== 'Verified'} />
              <p className="mt-2"><b>{shown.employee?.name}</b> · {fmtDate(isoDay(shown.clock_in_at))} {fmtIsoTime(shown.clock_in_at)} · {PLACE_LABEL[shown.place]}</p>
              <div className="mt-1"><VerifyBadge value={shown.verification} /></div>
              <dl className="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
                <dt className="text-mu">Coordinates</dt>
                <dd>{shown.latitude !== null ? `${shown.latitude.toFixed(5)}, ${shown.longitude?.toFixed(5)}` : 'not captured'}</dd>
                <dt className="text-mu">GPS accuracy</dt><dd>{shown.accuracy_m !== null ? `±${shown.accuracy_m} m` : '-'}</dd>
                {shown.site && (<><dt className="text-mu">Site</dt><dd>{shown.site}</dd></>)}
                {/* tracker-2-phase4-integrations 2.4: informational; the verification never depends on it. */}
                <dt className="text-mu">Address</dt>
                <dd>
                  {shown.address ?? 'not available'}
                  {shown.geocode_source === 'demo' && <span className="ml-1 text-mu">(demo address)</span>}
                  {me.isManager && shown.state && <span className="block text-mu">{shown.district ? `${shown.district}, ` : ''}{shown.state}</span>}
                  {me.isManager && !shown.address && (shown.latitude !== null || shown.map_link) && (
                    <Button variant="ghost" disabled={retryGeocode.isPending} onClick={() => retryGeocode.mutate(shown.id)}>Look up again</Button>
                  )}
                </dd>
                {shown.distance_m !== null && (
                  <>
                    <dt className="text-mu">Distance</dt>
                    <dd>{shown.distance_m} m from site{shown.radius_m ? ` (geofence ${shown.radius_m} m)` : ''}</dd>
                  </>
                )}
                {shown.review && (<><dt className="text-mu">Review</dt><dd>{shown.review.note} ({shown.review.by})</dd></>)}
              </dl>
              {(shown.map_link || shown.latitude !== null) && (
                <p className="mt-2">
                  <a
                    href={shown.map_link || `https://www.google.com/maps?q=${shown.latitude},${shown.longitude}`}
                    target="_blank"
                    rel="noopener noreferrer"
                  >
                    Open in Google Maps
                  </a>
                </p>
              )}
              <p className="mt-2 text-xs text-mu">A flag means the check could not confirm the location. It is a prompt for review, not a finding of misconduct.</p>
            </>
          ) : (
            <p className="text-mu">Clock in to record a location.</p>
          )}
        </Card>
      </div>

      {me.isManager && <WorkLocationsPanel />}

      {reviewing && (
        <FormDialog
          title={`Review ${reviewing.employee?.name ?? ''} · ${fmtDate(isoDay(reviewing.clock_in_at))}`}
          submitLabel="Mark reviewed"
          fields={[{ key: 'note', label: `${reviewing.verification}. Outcome of your review`, type: 'area' }]}
          onSubmit={async (v) => {
            const note = String(v.note ?? '').trim()
            if (!note) return 'Write a short note on what you confirmed.'
            await review.mutateAsync({ id: reviewing.id, note })
            setReviewing(null)
          }}
          onClose={() => setReviewing(null)}
        />
      )}
    </>
  )
}

// Stylised map from the prototype. It illustrates the record; the Google Maps link shows the real place.
function MapPreview({ flagged }: { flagged: boolean }) {
  return (
    <svg viewBox="0 0 300 180" className="block w-full rounded-md border border-bd" role="img" aria-label="Illustration of the clock-in location">
      <rect width="300" height="180" style={{ fill: 'var(--bg)' }} />
      <g style={{ stroke: 'var(--bd)', fill: 'none' }}>
        <path d="M0 120 L300 70" strokeWidth="7" />
        <path d="M90 0 L130 180" strokeWidth="7" />
        <path d="M200 0 L180 180" strokeWidth="5" />
        <path d="M0 40 L300 150" strokeWidth="3" />
      </g>
      <circle cx="150" cy="100" r="34" style={{ fill: flagged ? 'var(--s3)' : 'var(--ac)' }} opacity=".14" />
      <g transform="translate(150 100)">
        <path d="M0 0 C-14 -16 -14 -36 0 -36 C14 -36 14 -16 0 0Z" style={{ fill: flagged ? 'var(--s3)' : 'var(--s2)' }} />
        <circle cy="-24" r="5" style={{ fill: 'var(--card)' }} />
      </g>
    </svg>
  )
}
