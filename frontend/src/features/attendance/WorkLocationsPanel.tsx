import { useState, type FormEvent } from 'react'
import { ApiError } from '../../api/client'
import type { WorkLocationDto } from '../../api/attendance'
import { workLocationsApi } from '../../api/integrations'
import { Button, Card, Modal } from '../../components/ui'
import { useWorkLocations } from '../../hooks/useAttendance'
import { useSaveWorkLocation } from '../../hooks/useIntegrations'
import { MALAYSIAN_STATES } from '../../lib/constants'

const CONTROL = 'mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-tx focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

function LocationForm({ location, onClose }: { location?: WorkLocationDto; onClose: () => void }) {
  const save = useSaveWorkLocation()
  const [v, setV] = useState({
    name: location?.name ?? '', address: location?.address ?? '', latitude: location ? String(location.latitude) : '',
    longitude: location ? String(location.longitude) : '', radius_m: String(location?.radius_m ?? 200),
    is_office: location?.is_office ?? true, state: location?.state ?? '', district: location?.district ?? '',
  })
  const [suggestion, setSuggestion] = useState<{ text: string; apply: () => void } | null>(null)
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [busy, setBusy] = useState(false)
  const set = (key: keyof typeof v, value: string | boolean) => setV((cur) => ({ ...cur, [key]: value }))

  // Requirement 2.7: a suggestion the Manager confirms; nothing changes until they apply it and save.
  async function suggest() {
    setSuggestion(null)
    try {
      const res = await workLocationsApi.suggest(v.address)
      if (!res.data) return setSuggestion({ text: 'No match found for that address.', apply: () => {} })
      const r = res.data
      setSuggestion({
        text: `${r.address}${r.latitude !== null ? ` (${r.latitude.toFixed(5)}, ${r.longitude?.toFixed(5)})` : ''} · ${res.demo ? 'Demo address' : r.source}`,
        apply: () => setV((cur) => ({
          ...cur,
          latitude: r.latitude !== null ? String(r.latitude) : cur.latitude,
          longitude: r.longitude !== null ? String(r.longitude) : cur.longitude,
          state: r.state ?? cur.state, district: r.district ?? cur.district,
        })),
      })
    } catch (e) {
      setSuggestion({ text: e instanceof ApiError ? e.message : 'The lookup failed.', apply: () => {} })
    }
  }

  async function submit(e: FormEvent) {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    try {
      await save.mutateAsync({ id: location?.id, input: {
        name: v.name.trim(), address: v.address.trim() || null, latitude: Number(v.latitude), longitude: Number(v.longitude),
        radius_m: Number(v.radius_m), is_office: v.is_office, state: v.state || null, district: v.district.trim() || null,
      } })
      onClose()
    } catch (err) {
      if (err instanceof ApiError) setErrors(err.errors)
    } finally {
      setBusy(false)
    }
  }
  const err = (k: string) => errors[k]?.[0]

  return (
    <Modal title={location ? `Edit ${location.name}` : 'New work location'} onClose={onClose}>
      <form onSubmit={submit} className="flex flex-col gap-3 text-sm">
        <label className="text-xs font-medium text-mu">Name<input value={v.name} onChange={(e) => set('name', e.target.value)} className={CONTROL} /></label>
        {err('name') && <p role="alert" className="text-xs text-danger">{err('name')}</p>}
        <div>
          <label className="text-xs font-medium text-mu">Address<input value={v.address} onChange={(e) => set('address', e.target.value)} className={CONTROL} /></label>
          <Button variant="ghost" disabled={v.address.trim().length < 3} onClick={() => void suggest()}>Suggest coordinates</Button>
          {suggestion && (
            <p role="status" className="mt-1 rounded-lg bg-bg px-2 py-1.5 text-xs">
              {suggestion.text} <Button variant="ghost" onClick={() => { suggestion.apply(); setSuggestion(null) }}>Use this</Button>
            </p>
          )}
        </div>
        <div className="grid grid-cols-3 gap-2">
          <label className="text-xs font-medium text-mu">Latitude<input inputMode="decimal" value={v.latitude} onChange={(e) => set('latitude', e.target.value)} className={CONTROL} /></label>
          <label className="text-xs font-medium text-mu">Longitude<input inputMode="decimal" value={v.longitude} onChange={(e) => set('longitude', e.target.value)} className={CONTROL} /></label>
          <label className="text-xs font-medium text-mu">Radius (m)<input inputMode="numeric" value={v.radius_m} onChange={(e) => set('radius_m', e.target.value)} className={CONTROL} /></label>
        </div>
        {(err('latitude') || err('longitude') || err('radius_m')) && <p role="alert" className="text-xs text-danger">{err('latitude') ?? err('longitude') ?? err('radius_m')}</p>}
        <div className="grid grid-cols-2 gap-2">
          <label className="text-xs font-medium text-mu">State (for alerts)
            <select value={v.state} onChange={(e) => set('state', e.target.value)} className={CONTROL}>
              <option value="">Not set</option>
              {MALAYSIAN_STATES.map((s) => <option key={s} value={s}>{s}</option>)}
            </select>
          </label>
          <label className="text-xs font-medium text-mu">District<input value={v.district} onChange={(e) => set('district', e.target.value)} className={CONTROL} /></label>
        </div>
        <label className="flex items-center gap-2"><input type="checkbox" checked={v.is_office} onChange={(e) => set('is_office', e.target.checked)} /> Office (otherwise a client site)</label>
        <div className="flex justify-end gap-2">
          <Button onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" disabled={busy}>Save</Button>
        </div>
      </form>
    </Modal>
  )
}

// tracker-2-phase4-integrations 2.7 and 4.1: Managers keep work locations, with the state used for alerts.
export function WorkLocationsPanel() {
  const locations = useWorkLocations()
  const [editing, setEditing] = useState<WorkLocationDto | 'new' | null>(null)

  return (
    <Card>
      <div className="mb-2 flex items-center justify-between gap-2">
        <h3 className="text-sm font-semibold">Work locations</h3>
        <Button onClick={() => setEditing('new')}>+ Add</Button>
      </div>
      <ul className="flex flex-col divide-y divide-bd text-sm">
        {(locations.data ?? []).map((l) => (
          <li key={l.id} className="flex items-center justify-between gap-2 py-1.5">
            <span className="min-w-0">
              <span className="font-medium">{l.name}</span>
              <span className="block text-xs text-mu">{l.is_office ? 'Office' : 'Client site'} · {l.radius_m} m · {l.state ?? 'state not set'}</span>
            </span>
            <Button variant="ghost" onClick={() => setEditing(l)}>Edit</Button>
          </li>
        ))}
      </ul>
      {editing && <LocationForm location={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} />}
    </Card>
  )
}
