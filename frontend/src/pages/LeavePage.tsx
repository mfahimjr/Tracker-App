import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { TabPanel, TabSwitcher, type TabDef } from '../components/TabSwitcher'
import { Button, Card, EmptyState, ErrorState, Modal, Skeleton, Tag, TableScroll, td, th } from '../components/ui'
import type { LeaveDto, LeaveInput, LeavePeriod, LeaveType } from '../api/leaves'
import { LEAVE_PERIODS, LEAVE_TYPES } from '../lib/constants'
import { addDays, fmtDate, isIsoDate, today } from '../lib/format'
import { AvailabilityStrip } from '../features/leave/AvailabilityStrip'
import { CancelLeaveDialog } from '../features/leave/CancelLeaveDialog'
import { DecisionPanel, type DecisionAction } from '../features/leave/DecisionPanel'
import { HistoryPanel } from '../features/leave/HistoryPanel'
import { LeaveForm } from '../features/leave/LeaveForm'
import { LeaveListTab } from '../features/leave/LeaveListTab'
import { LeaveMonthCalendar } from '../features/leave/LeaveMonthCalendar'
import { LeaveSummaryPanel } from '../features/leave/LeaveSummaryPanel'
import { StatusBadge } from '../features/leave/StatusBadge'
import { canCancelLeave, canEditLeave, showDecisionPanel } from '../features/leave/leaveActions'
import { PERIOD_LABEL, TYPE_COLOR, dateRange, monthGrid } from '../features/leave/meta'
import { useAuth } from '../auth/useAuth'
import { useMe } from '../store/useMe'
import { useTabParam } from '../hooks/useTabParam'
import { useUserOptions } from '../hooks/useUserOptions'
import {
  useDecideLeave,
  useLeave,
  useLeaveAvailability,
  useLeaveCalendar,
  useLeaveRoster,
  useLeaveSummary,
  useLeaves,
  useSaveLeave,
} from '../hooks/useLeaves'

const TAB_KEYS = ['daily', 'all', 'approvals'] as const

// ?type=&from=&to=&period=&reason= from an Assistant leave draft (tracker-2-phase4-ai 7.1). Unknown values are ignored.
function leaveDraft(params: URLSearchParams) {
  const type = params.get('type')
  const period = params.get('period')
  const date = (v: string | null) => (v && /^\d{4}-\d{2}-\d{2}$/.test(v) ? v : undefined)
  return {
    ...(LEAVE_TYPES.includes(type as LeaveType) ? { type: type as LeaveType } : {}),
    ...(LEAVE_PERIODS.includes(period as LeavePeriod) ? { period: period as LeavePeriod } : {}),
    ...(date(params.get('from')) ? { from: date(params.get('from')) } : {}),
    ...(date(params.get('to')) ? { to: date(params.get('to')) } : {}),
    ...(params.get('reason') ? { reason: params.get('reason')!.slice(0, 2000) } : {}),
  }
}

export default function LeavePage() {
  const me = useMe()
  const { user } = useAuth()
  // ?tab= and ?date= survive a reload (spec 14.3, 14.20). Tab changes replace the
  // history entry like the other tabbed pages, so Back leaves the page instead of
  // stepping through tabs.
  const [requested, setTab] = useTabParam(TAB_KEYS, 'daily')
  // Approvals is manager-only; Staff following such a link land on the roster.
  const tab = requested === 'approvals' && !me.isManager ? 'daily' : requested
  const [searchParams, setSearchParams] = useSearchParams()
  const dateParam = searchParams.get('date')
  const rosterDay = isIsoDate(dateParam) ? dateParam : today()
  // Replace, so stepping day by day does not fill the browser history. Other params are kept.
  const setRosterDay = (day: string) =>
    setSearchParams(
      (prev) => {
        const next = new URLSearchParams(prev)
        next.set('date', day)
        return next
      },
      { replace: true },
    )
  const tabs: TabDef<(typeof TAB_KEYS)[number]>[] = [
    { key: 'daily', label: 'Daily Leave' },
    { key: 'all', label: me.isManager ? 'All Leave' : 'My Leave' },
    ...(me.isManager ? [{ key: 'approvals' as const, label: 'Approvals' }] : []),
  ]
  // ?new=1 opens the application form (quick-create) and ?leave=<id> a request's details (phase 2 completion 27.2).
  const [editing, setEditing] = useState<LeaveDto | 'new' | null>(() => (searchParams.get('new') ? 'new' : null))
  const [detailId, setDetailId] = useState<number | null>(() => Number(searchParams.get('leave')) || null)
  // The Approvals buttons open the detail with that action preselected in DecisionPanel.
  const [detailAction, setDetailAction] = useState<DecisionAction | undefined>(undefined)
  const openDetail = (id: number, action?: DecisionAction) => {
    setDetailAction(action)
    setDetailId(id)
  }
  const [cancelling, setCancelling] = useState<LeaveDto | null>(null)

  const roster = useLeaveRoster(rosterDay)
  // Daily Leave: the month of the selected date, availability for Managers only (spec 14.7, 14.8).
  const grid = monthGrid(rosterDay)
  const calendar = useLeaveCalendar(grid.from, grid.to)
  const availability = useLeaveAvailability(grid.from, grid.to, me.isManager)
  const summary = useLeaveSummary()
  // Approvals: Pending applications only. The API caps per_page at 100 (spec 7.5). Overlap and
  // staffing warnings come from GET /leaves/{id}, shown in DecisionPanel (spec 9.6, 9.7).
  const approvals = useLeaves({ status: 'Pending', per_page: 100 })
  const people = useUserOptions()
  const save = useSaveLeave()
  const decide = useDecideLeave()

  const pending = approvals.data?.data ?? []
  const pendingTotal = approvals.data?.meta?.total ?? pending.length

  // useSaveLeave toasts the result. LeaveForm shows 422 errors beside its fields.
  async function submit(input: LeaveInput) {
    await save.mutateAsync({ id: editing && editing !== 'new' ? editing.id : undefined, input })
    setEditing(null)
  }

  // Only CancelLeaveDialog's confirm button reaches here (spec 14.18); decisions go through
  // DecisionPanel. useDecideLeave toasts both outcomes; on failure the dialog stays open.
  function cancelLeave(leave: LeaveDto, note?: string) {
    decide.mutate({ id: leave.id, action: 'cancel', note }, { onSuccess: () => setCancelling(null) })
  }

  return (
    <>
      <TabSwitcher
        id="leave-tabs"
        label="Leave sections"
        tabs={tabs}
        selected={tab}
        onSelect={setTab}
        actions={<Button variant="primary" onClick={() => setEditing('new')}>Apply for leave</Button>}
      />

      <TabPanel tabsId="leave-tabs" tabKey={tab}>
        {tab === 'daily' && (
          <>
          <Card>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
              <h3 className="text-sm font-semibold">
                Daily leave roster · {fmtDate(rosterDay)}
                {rosterDay === today() ? ' (today)' : ''}
              </h3>
              <div className="flex flex-wrap gap-1.5">
                <Button aria-label="Previous day" onClick={() => setRosterDay(addDays(rosterDay, -1))}>‹</Button>
                <input
                  type="date"
                  aria-label="Roster date"
                  value={rosterDay}
                  onChange={(e) => e.target.value && setRosterDay(e.target.value)}
                  className="rounded-md border border-bd bg-card px-2 py-1.5 text-tx focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40"
                />
                <Button aria-label="Next day" onClick={() => setRosterDay(addDays(rosterDay, 1))}>›</Button>
                <Button onClick={() => setRosterDay(today())}>Today</Button>
              </div>
            </div>
            {roster.isError ? (
              <ErrorState title="Could not load the roster" onRetry={() => roster.refetch()} />
            ) : (
              <TableScroll>
                <table className="w-full min-w-130 border-collapse">
                  <thead>
                    <tr>
                      {['Employee', 'Type', 'Period', 'Dates', 'Relief person', ...(me.isManager ? ['Status'] : [])].map((h) => (
                        <th key={h} className={th}>{h}</th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {roster.isPending && (
                      <tr><td colSpan={6} className="py-3"><Skeleton className="h-5 w-full" /></td></tr>
                    )}
                    {roster.data?.length === 0 && (
                      <tr><td colSpan={6} className="py-3 text-mu">No one is on leave this day.</td></tr>
                    )}
                    {roster.data?.map((l) => (
                      <tr key={l.id}>
                        <td className={td}><b>{l.employee.name}</b></td>
                        <td className={td}><Tag color={TYPE_COLOR[l.type]}>{l.type}</Tag></td>
                        <td className={td}>{PERIOD_LABEL[l.period]}</td>
                        <td className={td}>{dateRange(l.from, l.to)}</td>
                        <td className={td}>{l.relief || <span className="text-mu">-</span>}</td>
                        {me.isManager && <td className={td}><StatusBadge status={l.status} /></td>}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </TableScroll>
            )}
          </Card>
          <div className="grid grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(260px,1fr)]">
            <Card>
              {me.isManager && (
                <AvailabilityStrip day={rosterDay} month={grid.month} availability={availability} onSelect={setRosterDay} />
              )}
              <LeaveMonthCalendar
                day={rosterDay}
                onSelect={setRosterDay}
                events={calendar}
                availability={me.isManager ? availability : undefined}
              />
            </Card>
            <Card>
              <LeaveSummaryPanel summary={summary} onReviewPending={me.isManager ? () => setTab('approvals') : undefined} />
            </Card>
          </div>
          </>
        )}

        {tab === 'all' && (
          <LeaveListTab
            isManager={me.isManager}
            actions={{ onDetails: (l) => openDetail(l.id), onEdit: setEditing, onCancel: setCancelling }}
          />
        )}

        {tab === 'approvals' && (
          <Card>
            <h3 className="mb-3 text-sm font-semibold">Pending applications ({pendingTotal})</h3>
            {approvals.isPending && <Skeleton className="h-16 w-full" />}
            {approvals.isError && <ErrorState title="Could not load pending applications" onRetry={() => approvals.refetch()} />}
            {approvals.data && pending.length === 0 && (
              <EmptyState title="Nothing to approve" message="New leave applications appear here." />
            )}
            <div className="flex flex-col gap-2.5">
              {pending.map((l) => (
                <div key={l.id} className="rounded-xl border border-bd bg-bg/60 px-4 py-3">
                  <div className="flex flex-wrap items-center gap-2">
                    <b>{l.employee?.name}</b>
                    <Tag color={TYPE_COLOR[l.type]}>{l.type}</Tag>
                    <span className="text-sm">{dateRange(l.from, l.to)} · {l.days} day(s) · {PERIOD_LABEL[l.period]}</span>
                    <StatusBadge status={l.status} />
                  </div>
                  {l.reason && <p className="mt-1 text-sm break-words">{l.reason}</p>}
                  <p className="mt-1 text-xs text-mu">Relief: {l.relief?.name ?? 'none'}</p>
                  {/* Each button opens the detail with DecisionPanel, so every decision shows the warnings first. */}
                  {l.can.decide ? (
                    <div className="mt-1.5 flex flex-wrap gap-1">
                      <Button variant="ghost" onClick={() => openDetail(l.id, 'approve')}>Approve</Button>
                      <Button variant="danger" onClick={() => openDetail(l.id, 'reject')}>Reject</Button>
                      <Button variant="ghost" onClick={() => openDetail(l.id, 'requestClarification')}>Ask for clarification</Button>
                    </div>
                  ) : (
                    <p className="mt-1.5 text-xs text-mu">Your own application. Another manager decides it.</p>
                  )}
                </div>
              ))}
            </div>
          </Card>
        )}
      </TabPanel>

      {editing && (
        <LeaveForm
          leave={editing === 'new' ? undefined : editing}
          isManager={me.isManager}
          currentUser={user ? { id: user.id, name: user.name } : null}
          people={people.data ?? []}
          draft={editing === 'new' ? leaveDraft(searchParams) : undefined}
          onSubmit={submit}
          onClose={() => setEditing(null)}
        />
      )}

      {/* The detail closes first so only one dialog listens for Escape at a time. */}
      {detailId !== null && (
        <LeaveDetail
          id={detailId}
          isManager={me.isManager}
          initialAction={detailAction}
          onClose={() => setDetailId(null)}
          onEdit={(l) => { setDetailId(null); setEditing(l) }}
          onCancel={(l) => { setDetailId(null); setCancelling(l) }}
        />
      )}

      {cancelling && (
        <CancelLeaveDialog
          leave={cancelling}
          busy={decide.isPending}
          onConfirm={(note) => cancelLeave(cancelling, note)}
          onClose={() => setCancelling(null)}
        />
      )}
    </>
  )
}

function LeaveDetail({
  id,
  isManager,
  initialAction,
  onClose,
  onEdit,
  onCancel,
}: {
  id: number
  isManager: boolean
  initialAction?: DecisionAction
  onClose: () => void
  onEdit: (leave: LeaveDto) => void
  onCancel: (leave: LeaveDto) => void
}) {
  const detail = useLeave(id)
  const l = detail.data
  return (
    <Modal title="Leave application" onClose={onClose} wide>
      {detail.isPending && <Skeleton className="h-24 w-full" />}
      {detail.isError && <ErrorState title="Could not load this application" onRetry={() => detail.refetch()} />}
      {l && (
        // History sits beside the details on wide screens and stacks below them on narrow ones (spec 14.15).
        // minmax(0, 1fr) and break-words keep a long reason or file name from widening the modal on phones.
        <div className="grid gap-4 md:grid-cols-[minmax(0,1fr)_16rem]">
          <dl className="grid content-start grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1.5 text-sm break-words">
            <dt className="text-mu">Employee</dt><dd>{l.employee?.name}</dd>
            <dt className="text-mu">Type</dt><dd>{l.type} · {PERIOD_LABEL[l.period]}</dd>
            <dt className="text-mu">Dates</dt><dd>{dateRange(l.from, l.to)} ({l.days} working day(s))</dd>
            <dt className="text-mu">Status</dt><dd><StatusBadge status={l.status} /></dd>
            <dt className="text-mu">Reason</dt><dd>{l.reason ?? '-'}</dd>
            <dt className="text-mu">Attachment</dt><dd>{l.attachment_name ?? 'none'}</dd>
            <dt className="text-mu">Relief</dt><dd>{l.relief?.name ?? '-'}</dd>
            {l.notes && (<><dt className="text-mu">Notes</dt><dd>{l.notes}</dd></>)}
          </dl>
          <HistoryPanel history={l.history ?? []} className="md:border-l md:border-bd md:pl-4" />
        </div>
      )}
      {/* Keyed by id so a different application starts with a fresh note. After a decision the
          refetched record is no longer Pending and the panel disappears (spec 14.14). */}
      {l && showDecisionPanel(l, isManager) && (
        <DecisionPanel key={l.id} leave={l} initialAction={initialAction} onRefresh={() => detail.refetch()} />
      )}
      <div className="mt-4 flex flex-wrap justify-end gap-2">
        {l && canEditLeave(l) && <Button onClick={() => onEdit(l)}>Edit</Button>}
        {l && canCancelLeave(l) && <Button variant="danger" onClick={() => onCancel(l)}>Cancel leave</Button>}
        <Button onClick={onClose}>Close</Button>
      </div>
    </Modal>
  )
}
