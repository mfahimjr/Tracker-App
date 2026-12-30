import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { profileApi } from '../../api/profile'
import { useAuth } from '../../auth/useAuth'
import { Button, Card } from '../../components/ui'
import { useFeedback } from '../../feedback/useFeedback'
import { MALAYSIAN_STATES } from '../../lib/constants'

// tracker-2-phase4-integrations 4.2: the state used to match weather and flood alerts, besides where you clock in.
export function AlertAreaCard() {
  const { user, setUser } = useAuth()
  const qc = useQueryClient()
  const { toast } = useFeedback()
  const [state, setState] = useState(user?.state ?? '')
  const [busy, setBusy] = useState(false)

  async function save() {
    setBusy(true)
    try {
      setUser(await profileApi.update({ state: state || null }))
      await qc.invalidateQueries({ queryKey: ['alerts'] })
      toast('Alert area saved')
    } catch {
      toast('Could not save the alert area. Try again.')
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card>
      <h3 className="mb-1 text-sm font-semibold">Alert area</h3>
      <p className="mb-2 text-sm text-mu">Weather and flood alerts for this state show on your Dashboard, as well as alerts for where you last clocked in.</p>
      <div className="flex flex-wrap items-center gap-2">
        <label className="sr-only" htmlFor="alert-state">State</label>
        <select id="alert-state" value={state} onChange={(e) => setState(e.target.value)} className="rounded-lg border border-bd bg-card px-3 py-2 text-sm">
          <option value="">Not set</option>
          {MALAYSIAN_STATES.map((s) => <option key={s} value={s}>{s}</option>)}
        </select>
        <Button disabled={busy || state === (user?.state ?? '')} onClick={() => void save()}>Save</Button>
      </div>
    </Card>
  )
}
