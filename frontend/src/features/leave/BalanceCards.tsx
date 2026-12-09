import { ErrorState, Skeleton, Stat } from '../../components/ui'
import type { LeaveBalance, LeaveType } from '../../api/leaves'
import { LEAVE_TYPES } from '../../lib/constants'
import { useLeaveBalances } from '../../hooks/useLeaves'
import { TYPE_COLOR } from './meta'

// One card per Leave_Type with Entitlement, used, pending and remaining days (spec 8.1, 14.10).
// Without userId the API returns the viewer's own balance; Managers may pass a user (spec 8.2).
export function BalanceCards({ userId, name }: { userId?: number; name?: string }) {
  const balances = useLeaveBalances(userId)

  if (balances.isError) {
    return <ErrorState title="Could not load leave balances" onRetry={() => balances.refetch()} />
  }

  const items: (LeaveBalance | { type: LeaveType })[] = balances.data?.data ?? LEAVE_TYPES.map((type) => ({ type }))
  return (
    <section aria-label="Leave balances" className="mb-4">
      <h3 className="mb-2 text-sm font-semibold">
        {name ? `${name}’s balance` : 'My balance'}
        {balances.data ? ` · ${balances.data.year}` : ''}
      </h3>
      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {items.map((b) => (
          <Stat
            key={b.type}
            small
            accent={TYPE_COLOR[b.type]}
            label={`${b.type} leave`}
            value={
              !('used' in b) ? (
                <Skeleton className="h-12 w-full" />
              ) : (
                <dl className="grid grid-cols-2 gap-x-3 gap-y-0.5 text-sm font-normal">
                  <dt className="text-mu">Entitlement</dt>
                  {/* Unpaid has no cap (spec 2.13, 8.10). */}
                  <dd>{b.entitled === null ? 'No cap' : `${b.entitled} days`}</dd>
                  <dt className="text-mu">Used</dt>
                  <dd>{b.used} days</dd>
                  <dt className="text-mu">Pending</dt>
                  <dd>{b.pending} days</dd>
                  <dt className="text-mu">Remaining</dt>
                  <dd className="font-semibold">{b.remaining === null ? 'No cap' : `${b.remaining} days`}</dd>
                </dl>
              )
            }
          />
        ))}
      </div>
    </section>
  )
}
