import { useEffect, useRef, useState, type FormEvent } from 'react'
import type { TaskDto } from '../../../api/tasks'
import { useAuth } from '../../../auth/useAuth'
import { Button, ErrorState, Skeleton, Tag } from '../../../components/ui'
import { useFeedback } from '../../../feedback/useFeedback'
import { useUpdateTask } from '../../../hooks/useTasks'
import {
  useAddComment,
  useAddSubtask,
  useComments,
  useRemoveComment,
  useRemoveSubtask,
  useSubtasks,
  useTaskHistory,
  useUpdateComment,
  useUpdateSubtask,
} from '../../../hooks/useTaskDetails'
import { fmtDate } from '../../../lib/format'
import { FIELD } from '../ProjectFilterBar'
import { ActivityList } from './ActivityList'
import { taskStatus } from './ActionItemsTab'
import { fmtStamp } from './stamp'

interface Props {
  task: TaskDto
  // The project owner may edit descriptions too (spec 5.2).
  projectOwnerId: number | null | undefined
  onClose: () => void
}

// Spec 5.1, 5.9 to 5.11: details of one action item in a side panel. Comment bodies are rendered as
// plain text by React and never as HTML.
export function ActionItemDrawer({ task, projectOwnerId, onClose }: Props) {
  const { user } = useAuth()
  const { confirm } = useFeedback()
  const isManager = user?.role !== 'Staff'
  const canEditDescription = isManager || task.owner?.id === user?.id || projectOwnerId === user?.id
  const panelRef = useRef<HTMLElement>(null)
  const update = useUpdateTask()
  const subtasks = useSubtasks(task.id)
  const comments = useComments(task.id)
  const history = useTaskHistory(task.project_id, task.id)
  const addSubtask = useAddSubtask()
  const updateSubtask = useUpdateSubtask()
  const removeSubtask = useRemoveSubtask()
  const addComment = useAddComment()
  const updateComment = useUpdateComment()
  const removeComment = useRemoveComment()
  const [description, setDescription] = useState(task.description ?? '')
  const [subtaskText, setSubtaskText] = useState('')
  const [commentBody, setCommentBody] = useState('')
  const [editingComment, setEditingComment] = useState<{ id: number; body: string } | null>(null)
  const s = taskStatus(task)

  useEffect(() => {
    panelRef.current?.querySelector<HTMLButtonElement>('button')?.focus()
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose()
    }
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [onClose])

  function saveDescription(e: FormEvent) {
    e.preventDefault()
    update.mutate({ id: String(task.id), input: { description: description.trim() || null } })
  }
  function submitSubtask(e: FormEvent) {
    e.preventDefault()
    const text = subtaskText.trim()
    if (!text) return
    addSubtask.mutate({ taskId: task.id, text }, { onSuccess: () => setSubtaskText('') })
  }
  function submitComment(e: FormEvent) {
    e.preventDefault()
    const body = commentBody.trim()
    if (!body) return
    addComment.mutate({ taskId: task.id, body }, { onSuccess: () => setCommentBody('') })
  }
  function saveComment(e: FormEvent) {
    e.preventDefault()
    if (!editingComment || !editingComment.body.trim()) return
    updateComment.mutate({ taskId: task.id, id: editingComment.id, body: editingComment.body.trim() }, { onSuccess: () => setEditingComment(null) })
  }
  async function deleteComment(id: number) {
    if (!(await confirm('Delete this comment?'))) return
    removeComment.mutate({ taskId: task.id, id })
  }

  const subs = subtasks.data ?? []
  const subsDone = subs.filter((x) => x.done).length

  return (
    <div className="fixed inset-0 z-40 flex justify-end bg-nav/60 backdrop-blur-sm" onClick={onClose}>
      <aside
        ref={panelRef}
        role="dialog"
        aria-modal="true"
        aria-label={`Action item: ${task.text}`}
        className="flex h-full w-full max-w-xl flex-col gap-5 overflow-y-auto border-l border-bd bg-card p-6 shadow-pop"
        onClick={(e) => e.stopPropagation()}
      >
        <header className="flex items-start justify-between gap-3">
          <div>
            <h2 className="text-xl font-semibold tracking-tight">{task.text}</h2>
            <p className="mt-1 flex flex-wrap items-center gap-2 text-sm text-mu">
              <Tag color={s.color}>{s.text}</Tag>
              <span>{task.priority} priority</span>
              <span>Due {fmtDate(task.due)}</span>
              <span>Owner {task.owner?.name ?? 'unassigned'}</span>
            </p>
          </div>
          <Button onClick={onClose} aria-label="Close action item">Close</Button>
        </header>

        <section aria-labelledby="ai-description">
          <h3 id="ai-description" className="mb-1 text-sm font-semibold">Description</h3>
          {canEditDescription ? (
            <form onSubmit={saveDescription} className="flex flex-col gap-2">
              <textarea
                aria-label="Description"
                rows={4}
                maxLength={5000}
                value={description}
                onChange={(e) => setDescription(e.target.value)}
                className={`${FIELD} w-full`}
              />
              <div>
                <Button type="submit" variant="primary" disabled={update.isPending || description === (task.description ?? '')}>Save description</Button>
              </div>
            </form>
          ) : (
            <p className="text-sm whitespace-pre-wrap">{task.description || <span className="text-mu">No description.</span>}</p>
          )}
        </section>

        <section aria-labelledby="ai-subtasks">
          <h3 id="ai-subtasks" className="mb-1 text-sm font-semibold">Subtasks{subs.length > 0 && ` (${subsDone}/${subs.length})`}</h3>
          {subtasks.isPending && <Skeleton className="h-12" />}
          {subtasks.isError && <ErrorState title="Could not load subtasks" onRetry={() => void subtasks.refetch()} />}
          {subtasks.isSuccess && subs.length === 0 && <p className="text-sm text-mu">No subtasks yet.</p>}
          <ul className="flex flex-col gap-1">
            {subs.map((x) => (
              <li key={x.id} className="flex items-center gap-2 text-sm">
                <input
                  type="checkbox"
                  className="size-4.5"
                  aria-label={`Mark subtask "${x.text}" done`}
                  checked={x.done}
                  disabled={updateSubtask.isPending}
                  onChange={(e) => updateSubtask.mutate({ taskId: task.id, id: x.id, input: { done: e.target.checked } })}
                />
                <span className={`flex-1 ${x.done ? 'text-mu line-through' : ''}`}>{x.text}</span>
                <Button variant="ghost" aria-label={`Remove subtask "${x.text}"`} onClick={() => removeSubtask.mutate({ taskId: task.id, id: x.id })}>Remove</Button>
              </li>
            ))}
          </ul>
          <form onSubmit={submitSubtask} className="mt-2 flex gap-2">
            <input aria-label="New subtask" maxLength={200} value={subtaskText} onChange={(e) => setSubtaskText(e.target.value)} placeholder="Add a subtask" className={`${FIELD} flex-1`} />
            <Button type="submit" disabled={!subtaskText.trim() || addSubtask.isPending}>Add</Button>
          </form>
        </section>

        <section aria-labelledby="ai-comments">
          <h3 id="ai-comments" className="mb-1 text-sm font-semibold">Comments</h3>
          {comments.isPending && <Skeleton className="h-12" />}
          {comments.isError && <ErrorState title="Could not load comments" onRetry={() => void comments.refetch()} />}
          {comments.isSuccess && comments.data.length === 0 && <p className="text-sm text-mu">No comments yet.</p>}
          <ul className="flex flex-col gap-3">
            {comments.data?.map((c) => (
              <li key={c.id} className="rounded-lg border border-bd p-3 text-sm">
                <p className="mb-1 flex flex-wrap justify-between gap-2 text-xs text-mu">
                  <span className="font-medium text-fg">{c.author?.name ?? 'Former member'}</span>
                  <span>{fmtStamp(c.created_at)}</span>
                </p>
                {editingComment?.id === c.id ? (
                  <form onSubmit={saveComment} className="flex flex-col gap-2">
                    <textarea
                      aria-label="Edit comment"
                      rows={3}
                      maxLength={2000}
                      value={editingComment.body}
                      onChange={(e) => setEditingComment({ id: c.id, body: e.target.value })}
                      className={`${FIELD} w-full`}
                    />
                    <div className="flex gap-2">
                      <Button type="submit" variant="primary" disabled={updateComment.isPending}>Save</Button>
                      <Button onClick={() => setEditingComment(null)}>Cancel</Button>
                    </div>
                  </form>
                ) : (
                  <p className="whitespace-pre-wrap">{c.body}</p>
                )}
                {editingComment?.id !== c.id && (c.can_edit || c.can_delete) && (
                  <div className="mt-1 flex gap-1">
                    {c.can_edit && <Button variant="ghost" onClick={() => setEditingComment({ id: c.id, body: c.body })}>Edit</Button>}
                    {c.can_delete && <Button variant="danger" onClick={() => void deleteComment(c.id)}>Delete</Button>}
                  </div>
                )}
              </li>
            ))}
          </ul>
          <form onSubmit={submitComment} className="mt-2 flex flex-col gap-2">
            <textarea aria-label="New comment" rows={3} maxLength={2000} value={commentBody} onChange={(e) => setCommentBody(e.target.value)} placeholder="Write a comment. Plain text only." className={`${FIELD} w-full`} />
            <div>
              <Button type="submit" variant="primary" disabled={!commentBody.trim() || addComment.isPending}>Add comment</Button>
            </div>
          </form>
        </section>

        <section aria-labelledby="ai-history">
          <h3 id="ai-history" className="mb-1 text-sm font-semibold">History</h3>
          {history.isPending && <Skeleton className="h-12" />}
          {history.isError && <ErrorState title="Could not load history" onRetry={() => void history.refetch()} />}
          {history.data && <ActivityList entries={history.data.data} />}
        </section>
      </aside>
    </div>
  )
}
