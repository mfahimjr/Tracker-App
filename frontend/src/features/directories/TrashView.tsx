import { Button, EmptyState, ErrorState, Skeleton, TableScroll, td, th } from '../../components/ui'
import { useFeedback } from '../../feedback/useFeedback'
import { usePurgeTrash, useRestoreTrash, useTrash } from '../../hooks/useDirectories'
import { fmtDisplayDateTime } from '../../lib/displayTime'

// Requirement 10.2: Managers only. A folder deleted with its contents is one row and comes back whole.
export function TrashView() {
  const trash = useTrash(true)
  const restore = useRestoreTrash()
  const purge = usePurgeTrash()
  const { confirm } = useFeedback()

  if (trash.isPending) return <Skeleton className="h-40" />
  if (trash.isError) return <ErrorState message="The Trash could not be loaded." onRetry={() => void trash.refetch()} />
  const { data: items, meta } = trash.data
  if (items.length === 0) return <EmptyState title="The Trash is empty" message={`Deleted folders and files stay here for ${meta.retention_days} days.`} />

  return (
    <>
      <p className="mb-2 text-sm text-mu">Items are deleted permanently {meta.retention_days} days after they were moved here.</p>
      <TableScroll>
        <table className="w-full min-w-170 border-collapse text-sm">
          <thead>
            <tr>{['Name', 'Was in', 'Deleted by', 'Deleted', 'Days left', ''].map((h) => <th key={h} className={th}>{h}</th>)}</tr>
          </thead>
          <tbody>
            {items.map((item) => (
              <tr key={`${item.type}-${item.id}`}>
                <td className={td}>
                  <span className="font-medium">{item.name}</span>
                  <span className="ml-1 text-xs text-mu">{item.type === 'folder' ? 'folder' : 'file'}</span>
                </td>
                <td className={td + ' text-mu'}>{item.location.length ? item.location.join(' / ') : 'Top level'}</td>
                <td className={td}>{item.deleted_by?.name ?? '-'}</td>
                <td className={td + ' whitespace-nowrap'}>{fmtDisplayDateTime(item.deleted_at)}</td>
                <td className={td}>{item.days_left}</td>
                <td className={td + ' text-right whitespace-nowrap'}>
                  <Button variant="ghost" disabled={restore.isPending} onClick={() => restore.mutate({ type: item.type, id: item.id })}>Restore</Button>
                  <Button
                    variant="danger"
                    disabled={purge.isPending}
                    onClick={async () => {
                      const what = item.type === 'folder' ? `the folder "${item.name}" and everything in it` : `"${item.name}"`
                      if (await confirm(`Delete ${what} permanently? This cannot be undone.`)) purge.mutate({ type: item.type, id: item.id })
                    }}
                  >
                    Delete permanently
                  </Button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </TableScroll>
    </>
  )
}
