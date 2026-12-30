import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { invoicesApi } from '../../../api/finance'
import { costingApi } from '../../../api/financeExtras'
import { Card, ErrorState, Skeleton, Tag } from '../../../components/ui'
import { fmtDate, money } from '../../../lib/format'

// Managers only (spec 3.9); the API returns 403 to Staff as well. Money is whole sen.
export function BillingTab({ projectId }: { projectId: number }) {
  const invoices = useQuery({ queryKey: ['invoices', 'project', projectId], queryFn: () => invoicesApi.list({ project_id: projectId, per_page: 50 }) })
  const scenarios = useQuery({ queryKey: ['costing', 'project', projectId], queryFn: () => costingApi.list(projectId) })
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card className="!mb-0">
        <h3 className="mb-2 text-sm font-semibold">Invoices</h3>
        {invoices.isPending && <Skeleton className="h-16" />}
        {invoices.isError && <ErrorState title="Could not load invoices" onRetry={() => void invoices.refetch()} />}
        {invoices.data && invoices.data.data.length === 0 && <p className="text-sm text-mu">No invoices for this project.</p>}
        <ul className="flex flex-col gap-1.5 text-sm">
          {invoices.data?.data.map((inv) => (
            <li key={inv.id} className="flex flex-wrap items-center justify-between gap-2">
              <Link to={`/billing/invoices/${inv.id}`} className="font-medium text-ac hover:underline">{inv.number}</Link>
              <span className="text-mu">{fmtDate(inv.due_date)}</span>
              <Tag color="var(--s3)">{inv.display_status}</Tag>
              <span>{money(inv.total_sen)}</span>
            </li>
          ))}
        </ul>
      </Card>
      <Card className="!mb-0">
        <h3 className="mb-2 text-sm font-semibold">Costing scenarios</h3>
        {scenarios.isPending && <Skeleton className="h-16" />}
        {scenarios.isError && <ErrorState title="Could not load scenarios" onRetry={() => void scenarios.refetch()} />}
        {scenarios.data && scenarios.data.length === 0 && <p className="text-sm text-mu">No saved scenarios for this project.</p>}
        <ul className="flex flex-col gap-1.5 text-sm">
          {scenarios.data?.map((s) => (
            <li key={s.id}>
              <Link to="/billing?tab=costing" className="font-medium text-ac hover:underline">{s.name}</Link>
            </li>
          ))}
        </ul>
      </Card>
    </div>
  )
}