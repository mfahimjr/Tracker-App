import { useState } from 'react'
import { Search } from 'lucide-react'
import { Button, Card, ErrorState } from '../../components/ui'
import type { LeavePeriod, LeaveStatus, LeaveType } from '../../api/leaves'
import { LEAVE_PERIODS, LEAVE_TYPES } from '../../lib/constants'
import { useDebounced } from '../../hooks/useDebounced'
import { useLeaves } from '../../hooks/useLeaves'
import { useUserOptions } from '../../hooks/useUserOptions'
import { BalanceCards } from './BalanceCards'
import { EntitlementsDialog } from './EntitlementsDialog'
import { LeaveTable, type LeaveRowActions } from './LeaveTable'

const STATUSES: LeaveStatus[] = ['Pending', 'Approved', 'Rejected', 'Cancelled']
const PER_PAGE = 20
// Same focus ring as the other form controls (ProjectsPage SELECT, LeaveForm CONTROL).
const FOCUS = 'focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'
const select = `rounded-lg border border-bd bg-card px-2 py-1.5 text-sm text-tx ${FOCUS}`

// All Leave (Managers) / My Leave (Staff): server-paginated, server-filtered list plus the
// Applicant's Balance (spec 7.4, 7.5, 14.9, 14.10).
export function LeaveListTab({ isManager, actions }: { isManager: boolean; actions: LeaveRowActions }) {
  const [status, setStatus] = useState<LeaveStatus | ''>('')
  const [type, setType] = useState<LeaveType | ''>('')
  const [period, setPeriod] = useState<LeavePeriod | ''>('')
  const [applicant, setApplicant] = useState('')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [entitlementsOpen, setEntitlementsOpen] = useState(false)
  const debounced = useDebounced(search.trim())
  const people = useUserOptions()

  const userId = isManager && applicant ? Number(applicant) : undefined
  const list = useLeaves({
    status: status || undefined,
    type: type || undefined,
    period: period || undefined,
    user_id: userId,
    search: debounced || undefined,
    page,
    per_page: PER_PAGE,
  })
  const meta = list.data?.meta
  // A filter change starts again from page 1, so the current page cannot point past the end.
  const filter = <T,>(set: (v: T) => void) => (v: T) => { set(v); setPage(1) }

  return (
    <>
      <BalanceCards userId={userId} name={userId ? people.data?.find((p) => p.id === userId)?.name : undefined} />
      <Card>
        <div className="mb-3 flex flex-wrap items-end justify-between gap-2">
          <div className="flex flex-wrap items-center gap-2">
            <h3 className="text-sm font-semibold">{isManager ? 'All leave applications' : 'My leave applications'}</h3>
            {/* Managers only (spec 14.16); Staff never see the button or load entitlements. */}
            {isManager && <Button onClick={() => setEntitlementsOpen(true)}>Entitlements</Button>}
          </div>
          <div className="flex flex-wrap gap-2">
            <label className="relative min-w-48">
              <span className="sr-only">Search leave</span>
              <Search className="pointer-events-none absolute top-2 left-2.5 size-4 text-mu" aria-hidden="true" />
              <input
                type="search"
                placeholder={isManager ? 'Search applicant or reason' : 'Search reason'}
                value={search}
                onChange={(e) => filter(setSearch)(e.target.value)}
                className={`w-full rounded-lg border border-bd bg-card py-1.5 pr-3 pl-8 text-sm text-tx ${FOCUS}`}
              />
            </label>
            {isManager && (
              <select aria-label="Filter by applicant" value={applicant} onChange={(e) => filter(setApplicant)(e.target.value)} className={select}>
                <option value="">All applicants</option>
                {(people.data ?? []).map((p) => <option key={p.id} value={String(p.id)}>{p.name}</option>)}
              </select>
            )}
            <select
              aria-label="Filter by status"
              value={status}
              onChange={(e) => filter(setStatus)(e.target.value as LeaveStatus | '')}
              className={select}
            >
              <option value="">All statuses</option>
              {STATUSES.map((s) => <option key={s}>{s}</option>)}
            </select>
            <select
              aria-label="Filter by type"
              value={type}
              onChange={(e) => filter(setType)(e.target.value as LeaveType | '')}
              className={select}
            >
              <option value="">All types</option>
              {LEAVE_TYPES.map((t) => <option key={t}>{t}</option>)}
            </select>
            <select
              aria-label="Filter by period"
              value={period}
              onChange={(e) => filter(setPeriod)(e.target.value as LeavePeriod | '')}
              className={select}
            >
              <option value="">All periods</option>
              {LEAVE_PERIODS.map((p) => <option key={p}>{p}</option>)}
            </select>
          </div>
        </div>
        {list.isError ? (
          <ErrorState title="Could not load leave" onRetry={() => list.refetch()} />
        ) : (
          <LeaveTable rows={list.data?.data ?? []} loading={list.isPending} showApplicant={isManager} actions={actions} />
        )}
        {meta && meta.last_page > 1 && (
          <div className="mt-3 flex flex-wrap items-center justify-end gap-2 text-sm">
            <Button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
            <span className="text-mu">Page {meta.current_page} of {meta.last_page}</span>
            <Button disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
          </div>
        )}
      </Card>
      {isManager && entitlementsOpen && <EntitlementsDialog enabled={isManager} onClose={() => setEntitlementsOpen(false)} />}
    </>
  )
}
