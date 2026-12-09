import { Button, Skeleton, Tag, TableScroll, td, th } from '../../components/ui'
import type { LeaveDto } from '../../api/leaves'
import { PERIOD_LABEL, TYPE_COLOR, dateRange } from './meta'
import { StatusBadge } from './StatusBadge'
import { canCancelLeave, canEditLeave } from './leaveActions'

export interface LeaveRowActions {
  onDetails: (leave: LeaveDto) => void
  onEdit: (leave: LeaveDto) => void
  onCancel: (leave: LeaveDto) => void
}

// All Leave / My Leave columns (spec 14.9). Applicant is shown to Managers only.
export function LeaveTable({
  rows,
  loading,
  showApplicant,
  actions,
}: {
  rows: LeaveDto[]
  loading: boolean
  showApplicant: boolean
  actions: LeaveRowActions
}) {
  const headers = [...(showApplicant ? ['Applicant'] : []), 'Type', 'Dates', 'Period', 'Status', 'Relief person', 'Actions']
  return (
    <TableScroll>
      <table className="w-full min-w-180 border-collapse">
        <thead>
          <tr>
            {headers.map((h) => <th key={h} className={th}>{h}</th>)}
          </tr>
        </thead>
        <tbody>
          {loading &&
            [0, 1, 2].map((i) => (
              <tr key={i}><td colSpan={headers.length} className="py-2"><Skeleton className="h-6 w-full" /></td></tr>
            ))}
          {!loading && rows.length === 0 && (
            <tr><td colSpan={headers.length} className="py-3 text-mu">No leave applications match.</td></tr>
          )}
          {!loading &&
            rows.map((l) => (
              <tr key={l.id}>
                {showApplicant && <td className={td}>{l.employee?.name ?? <span className="text-mu">-</span>}</td>}
                <td className={td}><Tag color={TYPE_COLOR[l.type]}>{l.type}</Tag></td>
                <td className={td + ' whitespace-nowrap'}>
                  {dateRange(l.from, l.to)}
                  <span className="block text-xs text-mu">{l.days} day(s)</span>
                </td>
                <td className={td}>{PERIOD_LABEL[l.period]}</td>
                <td className={td}><StatusBadge status={l.status} /></td>
                <td className={td}>{l.relief?.name ?? <span className="text-mu">-</span>}</td>
                <td className={td + ' whitespace-nowrap'}>
                  <Button variant="ghost" onClick={() => actions.onDetails(l)}>Details</Button>
                  {canEditLeave(l) && (
                    <Button variant="ghost" onClick={() => actions.onEdit(l)}>Edit</Button>
                  )}
                  {canCancelLeave(l) && (
                    <Button variant="danger" onClick={() => actions.onCancel(l)}>Cancel</Button>
                  )}
                </td>
              </tr>
            ))}
        </tbody>
      </table>
    </TableScroll>
  )
}
