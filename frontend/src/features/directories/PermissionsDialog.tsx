import { useState } from 'react'
import type { AccessLevel, FolderDto, GrantDto, GrantSubject } from '../../api/directories'
import { Button, ErrorState, Modal, Skeleton } from '../../components/ui'
import { useFeedback } from '../../feedback/useFeedback'
import { useFolderGrants, useRemoveGrant, useSetGrant } from '../../hooks/useDirectories'
import { useUserOptions } from '../../hooks/useUserOptions'

const LEVELS: { value: AccessLevel; label: string }[] = [
  { value: 'view', label: 'View' },
  { value: 'edit', label: 'Edit' },
  { value: 'manage', label: 'Manage' },
]

const SELECT = 'rounded-lg border border-bd bg-card px-2 py-1.5 text-sm'

const subjectOf = (g: GrantDto): GrantSubject => (g.role ? { role: g.role } : { user_id: g.user!.id })
const labelOf = (g: GrantDto) => (g.role ? `Everyone with the ${g.role} role` : g.user?.name ?? 'Unknown user')

// Requirement 5.3: direct grants can be changed, inherited ones are shown read-only with their source.
export function PermissionsDialog({ folder, onClose }: { folder: FolderDto; onClose: () => void }) {
  const grants = useFolderGrants(folder.id)
  const users = useUserOptions()
  const setGrant = useSetGrant()
  const removeGrant = useRemoveGrant()
  const { confirm } = useFeedback()
  const [who, setWho] = useState('role:Staff')
  const [level, setLevel] = useState<AccessLevel>('view')

  const restricted = grants.data?.managers_only ?? folder.managers_only
  const subject = (value: string): GrantSubject =>
    value.startsWith('role:') ? { role: value.slice(5) as 'Admin' | 'Staff' } : { user_id: Number(value.slice(5)) }

  return (
    <Modal title={`Access to ${folder.name}`} onClose={onClose} wide>
      <p className="mb-3 text-sm text-mu">
        CEO and Admin can always manage every folder. Access given here also applies to every folder inside this one.
      </p>
      {restricted && (
        <p className="mb-3 rounded-lg bg-warning/10 px-3 py-2 text-sm text-warning">
          This folder is restricted to Managers. Staff cannot be given access.
        </p>
      )}

      {grants.isPending && <Skeleton className="h-24" />}
      {grants.isError && <ErrorState message="Access could not be loaded." onRetry={() => void grants.refetch()} />}
      {grants.data && (
        <>
          <h3 className="mb-1 text-sm font-semibold">Given on this folder</h3>
          {grants.data.direct.length === 0 && <p className="mb-3 text-sm text-mu">Nothing yet.</p>}
          <ul className="mb-4 flex flex-col gap-2">
            {grants.data.direct.map((g) => (
              <li key={g.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-bd px-3 py-2 text-sm">
                <span>{labelOf(g)}</span>
                <span className="flex items-center gap-2">
                  <select
                    aria-label={`Access level for ${labelOf(g)}`}
                    value={g.level}
                    onChange={(e) => setGrant.mutate({ folderId: folder.id, subject: subjectOf(g), level: e.target.value as AccessLevel })}
                    className={SELECT}
                  >
                    {LEVELS.map((l) => <option key={l.value} value={l.value}>{l.label}</option>)}
                  </select>
                  <Button
                    variant="danger"
                    onClick={async () => {
                      if (await confirm(`Remove access for ${labelOf(g)}?`)) removeGrant.mutate({ folderId: folder.id, subject: subjectOf(g) })
                    }}
                  >
                    Remove
                  </Button>
                </span>
              </li>
            ))}
          </ul>

          {grants.data.inherited.length > 0 && (
            <>
              <h3 className="mb-1 text-sm font-semibold">Inherited</h3>
              <ul className="mb-4 flex flex-col gap-2">
                {grants.data.inherited.map((g) => (
                  <li key={`${g.id}-${g.source_folder?.id}`} className="flex flex-wrap justify-between gap-2 rounded-lg bg-bg px-3 py-2 text-sm text-mu">
                    <span>{labelOf(g)}</span>
                    <span>{LEVELS.find((l) => l.value === g.level)?.label} · from {g.source_folder?.name}</span>
                  </li>
                ))}
              </ul>
            </>
          )}

          <h3 className="mb-1 text-sm font-semibold">Give access</h3>
          <div className="flex flex-wrap items-center gap-2">
            <select aria-label="Who" value={who} onChange={(e) => setWho(e.target.value)} className={SELECT + ' min-w-48 flex-1'}>
              {!restricted && <option value="role:Staff">Everyone with the Staff role</option>}
              <option value="role:Admin">Everyone with the Admin role</option>
              {(users.data ?? []).map((u) => <option key={u.id} value={`user:${u.id}`}>{u.name}</option>)}
            </select>
            <select aria-label="Access level" value={level} onChange={(e) => setLevel(e.target.value as AccessLevel)} className={SELECT}>
              {LEVELS.map((l) => <option key={l.value} value={l.value}>{l.label}</option>)}
            </select>
            <Button
              variant="primary"
              disabled={setGrant.isPending || (restricted && who === 'role:Staff')}
              onClick={() => setGrant.mutate({ folderId: folder.id, subject: subject(who), level })}
            >
              Give access
            </Button>
          </div>
        </>
      )}
      <div className="mt-4 flex justify-end">
        <Button onClick={onClose}>Close</Button>
      </div>
    </Modal>
  )
}
