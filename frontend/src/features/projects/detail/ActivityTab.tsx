import { useState } from 'react'
import { Button, Card, ErrorState, Skeleton } from '../../../components/ui'
import { useProjectActivity } from '../../../hooks/useTaskDetails'
import { ActivityList } from './ActivityList'

// Spec 3.7: newest first, 25 per page.
export function ActivityTab({ projectId }: { projectId: number }) {
  const [page, setPage] = useState(1)
  const q = useProjectActivity(projectId, page, 25)
  const meta = q.data?.meta
  return (
    <Card>
      {q.isPending && <Skeleton className="h-32" />}
      {q.isError && <ErrorState title="Could not load activity" onRetry={() => void q.refetch()} />}
      {q.data && <ActivityList entries={q.data.data} />}
      {meta && meta.last_page > 1 && (
        <div className="mt-3 flex items-center justify-center gap-3 text-sm">
          <Button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</Button>
          <span className="text-mu">Page {meta.current_page} of {meta.last_page}</span>
          <Button disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>Next</Button>
        </div>
      )}
    </Card>
  )
}