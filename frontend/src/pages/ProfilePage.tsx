import { GmailComposeDialog } from '../features/gmail/GmailComposeDialog'
import { AlertAreaCard } from '../features/alerts/AlertAreaCard'
import { useGmailStatus } from '../hooks/useIntegrations'
import { useRef, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useAuth } from '../auth/useAuth'
import { FormDialog, type FieldDef, type FormValues } from '../components/FormDialog'
import { Badge, Button, Card, EmptyState, ErrorState, Modal, Skeleton, TableScroll, td, th } from '../components/ui'
import { relatedPath, type AppNotification } from '../api/notifications'
import type { Reminder } from '../api/reminders'
import { useFeedback } from '../feedback/useFeedback'
import { Avatar } from '../components/Avatar'
import { NotificationPreferences } from '../features/profile/NotificationPreferences'
import { ReminderDialog } from '../features/profile/ReminderDialog'
import { useProfileActions } from '../features/profile/useProfileActions'
import { useNotifications } from '../hooks/useNotifications'
import { useDeleteReminder, useReminder, useReminders } from '../hooks/useReminders'
import { fmtDisplayDateTime } from '../lib/displayTime'
import { useMe } from '../store/useMe'
import { ThemeSwitcher } from '../layout/ThemeSwitcher'

type ProfileField = 'name' | 'phone' | 'email'

const LABEL: Record<ProfileField, string> = { name: 'Full name', phone: 'Mobile phone', email: 'Email' }

// Email changes need the current password (phase 2 completion 1.6, 7.4).
function fieldsFor(keys: ProfileField[]): FieldDef[] {
  const fields: FieldDef[] = keys.map((k) => ({ key: k, label: LABEL[k], type: k === 'email' ? 'email' : 'text' }))
  if (keys.includes('email')) fields.push({ key: 'current_password', label: 'Current password (needed to change your email)', type: 'password' })
  return fields
}

const gmailLink = (to: string, subject: string, body: string) =>
  `https://mail.google.com/mail/?view=cm&fs=1&to=${encodeURIComponent(to)}&su=${encodeURIComponent(subject)}&body=${encodeURIComponent(body)}`

export default function ProfilePage() {
  const me = useMe()
  const { logout } = useAuth()
  const { confirm } = useFeedback()
  const actions = useProfileActions()
  const [searchParams, setSearchParams] = useSearchParams()
  const [editing, setEditing] = useState<ProfileField[] | null>(null)
  const [reminderDialog, setReminderDialog] = useState<{ item?: Reminder } | null>(null)
  const gmail = useGmailStatus()
  const [compose, setCompose] = useState<{ initial: { to?: string; subject?: string; body?: string }; related?: { related_type: 'reminder'; related_id: number } } | null>(null)
  const [page, setPage] = useState(1)
  const fileInput = useRef<HTMLInputElement>(null)

  const reminders = useReminders({ page, per_page: 10 })
  const inbox = useNotifications({ per_page: 5 })
  const removeReminder = useDeleteReminder()

  // ?reminder=<id> opens that reminder: the edit form for its creator, details for others (phase 2 completion 27.4).
  const linkedId = Number(searchParams.get('reminder')) || null
  const linked = useReminder(linkedId)
  const closeLinked = () => {
    const next = new URLSearchParams(searchParams)
    next.delete('reminder')
    setSearchParams(next, { replace: true })
  }

// Overdue invoices now arrive as Billing notifications, so the inbox lists notifications only.
  async function deleteReminder(r: Reminder) {
    if (!(await confirm('Delete this reminder?'))) return
    removeReminder.mutate(r.id)
  }

  // Send via Gmail opens a compose window and leaves the status alone: delivery is automatic now (11.9).
  function sendGmail(r: Reminder) {
    const when = fmtDisplayDateTime(r.remind_at)
    const body = `Hi ${r.recipient.name},\n\nReminder: ${r.text}\nDue: ${when} (Malaysia time)\n\nFrom ${me.name}`
    // tracker-2-phase4-integrations 7.6: with Gmail connected, compose here; otherwise the browser compose window.
    if (gmail.data?.connected) {
      setCompose({ initial: { to: r.recipient_email, subject: `Reminder: ${r.text}`, body }, related: { related_type: 'reminder', related_id: r.id } })
      return
    }
    window.open(gmailLink(r.recipient_email, `Reminder: ${r.text}`, body), '_blank', 'noopener')
  }

  async function saveProfile(values: FormValues) {
    const input: Record<string, string> = {}
    for (const k of editing ?? []) input[k] = String(values[k] ?? '').trim()
    if (editing?.includes('name') && !input.name) return 'Enter a name.'
    if (values.current_password) input.current_password = String(values.current_password)
    await actions.updateProfile(input)
    setEditing(null)
  }

  return (
    <>
      <Card className="flex flex-wrap items-center gap-4">
        <Avatar name={me.name} photoUrl={me.photoUrl} size="size-16 text-2xl" />
        <div className="min-w-40 flex-1">
          <h2 className="text-xl font-semibold">{me.name}</h2>
          <p className="text-mu">{me.role} · {me.email}</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button onClick={() => fileInput.current?.click()}>Change photo</Button>
          {me.photoUrl && <Button variant="danger" onClick={() => void actions.removePhoto()}>Remove</Button>}
          <Button variant="primary" onClick={() => setEditing(['name', 'phone', 'email'])}>Edit profile</Button>
        </div>
        <input
          ref={fileInput}
          type="file"
          accept="image/jpeg,image/png,image/webp"
          hidden
          aria-label="Profile photo"
          onChange={(e) => {
            const file = e.target.files?.[0]
            e.target.value = ''
            if (file) void actions.uploadPhoto(file)
          }}
        />
      </Card>

      <Card>
        <h3 className="mb-2 text-sm font-semibold">Personal information</h3>
        <TableScroll>
          <table className="w-full border-collapse">
            <tbody>
              {(['name', 'phone', 'email'] as ProfileField[]).map((k) => (
                <tr key={k}>
                  <td className={td + ' w-36 text-mu'}>{LABEL[k]}</td>
                  <td className={td}>{me[k] || <span className="text-mu">-</span>}</td>
                  <td className={td + ' text-right'}>
                    <Button variant="ghost" onClick={() => setEditing([k])} aria-label={`Edit ${LABEL[k].toLowerCase()}`}>Edit</Button>
                  </td>
                </tr>
              ))}
              <tr>
                <td className={td + ' text-mu'}>Role</td>
                <td className={td}>{me.role}</td>
                <td className={td} />
              </tr>
            </tbody>
          </table>
        </TableScroll>
      </Card>

      <Card>
        <h3 className="mb-2 text-sm font-semibold">Notification settings</h3>
        <NotificationPreferences />
      </Card>

      <Card>
        <div className="mb-2 flex items-center justify-between gap-2">
          <h3 className="text-sm font-semibold">Inbox</h3>
          <Link to="/notifications" className="text-sm text-ac hover:underline">All notifications</Link>
        </div>
        {inbox.isPending && <Skeleton className="h-16" />}
        {inbox.isError && <ErrorState onRetry={() => inbox.refetch()} />}
        {inbox.data && inbox.data.data.length === 0 && <p className="text-mu">Nothing for you.</p>}
        {inbox.data?.data.map((n) => <InboxItem key={n.id} n={n} />)}
      </Card>

      <Card>
        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h3 className="text-sm font-semibold">Reminders</h3>
          <div className="flex gap-2">
            <Button onClick={() => (gmail.data?.connected ? setCompose({ initial: {} }) : window.open(gmailLink('', '', ''), '_blank', 'noopener'))}>Compose Gmail</Button>
            <Button variant="primary" onClick={() => setReminderDialog({})}>Set reminder</Button>
          </div>
        </div>
        {reminders.isPending && <Skeleton className="h-24" />}
        {reminders.isError && <ErrorState onRetry={() => reminders.refetch()} />}
        {reminders.data && reminders.data.data.length === 0 && (
          <EmptyState title="No reminders yet" message="Reminders you set or receive appear here." action={<Button variant="primary" onClick={() => setReminderDialog({})}>Set reminder</Button>} />
        )}
        {reminders.data && reminders.data.data.length > 0 && (
          <>
            <TableScroll>
              <table className="w-full min-w-180 border-collapse">
                <thead>
                  <tr>
                    {['Reminder', 'From', 'To', 'When', 'Email', 'Status', ''].map((h) => (
                      <th key={h} className={th}>{h}</th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {reminders.data.data.map((r) => (
                    <tr key={r.id}>
                      <td className={td}>{r.text}</td>
                      <td className={td}>{r.creator.name}</td>
                      <td className={td}>{r.recipient.name}</td>
                      <td className={td + ' whitespace-nowrap'}>{fmtDisplayDateTime(r.remind_at)}</td>
                      <td className={td}>{r.send_email ? 'Yes' : 'No'}</td>
                      <td className={td}>
                        <Badge tone={r.status === 'Sent' ? 'success' : 'info'}>{r.status}</Badge>
                      </td>
                      <td className={td + ' whitespace-nowrap'}>
                        <Button variant="ghost" onClick={() => sendGmail(r)}>Send via Gmail</Button>
                        {r.can_edit && <Button variant="ghost" onClick={() => setReminderDialog({ item: r })}>Edit</Button>}
                        {r.can_delete && <Button variant="danger" onClick={() => void deleteReminder(r)}>Delete</Button>}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableScroll>
            {reminders.data.meta.last_page > 1 && (
              <div className="mt-3 flex items-center justify-end gap-2 text-sm">
                <Button disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>Previous</Button>
                <span className="text-mu">Page {page} of {reminders.data.meta.last_page}</span>
                <Button disabled={page >= reminders.data.meta.last_page} onClick={() => setPage((p) => p + 1)}>Next</Button>
              </div>
            )}
          </>
        )}
      </Card>

      <Card>
        <h3 className="mb-2 text-sm font-semibold">Preferences</h3>
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-bd py-2.5">
          <div>
            Theme
            <br />
            <span className="text-xs text-mu">Saved to your account and used on every device</span>
          </div>
          <ThemeSwitcher />
        </div>
        <div className="flex items-center justify-between gap-2 py-2.5">
          <div>
            Session
            <br />
            <span className="text-xs text-mu">Sign out of this device</span>
          </div>
          <Button variant="danger" onClick={() => void logout()}>Log out</Button>
        </div>
        <p className="mt-2 text-xs text-mu">Signed in as {me.email} · <Link to="/settings" className="text-ac hover:underline">More settings</Link></p>
      </Card>

      {editing && (
        <FormDialog
          title={editing.length > 1 ? 'Edit profile' : `Edit ${LABEL[editing[0]].toLowerCase()}`}
          fields={fieldsFor(editing)}
          initial={Object.fromEntries(editing.map((k) => [k, me[k]]))}
          onSubmit={saveProfile}
          onClose={() => setEditing(null)}
        />
      )}

      {reminderDialog && <ReminderDialog reminder={reminderDialog.item} onClose={() => setReminderDialog(null)} />}

      {linkedId !== null && linked.isError && (
        <p role="alert" className="fixed right-4 bottom-20 z-30 rounded-lg bg-danger px-3 py-2 text-sm text-white">This item is not available</p>
      )}
      {linked.data && (linked.data.can_edit ? (
        <ReminderDialog reminder={linked.data} onClose={closeLinked} />
      ) : (
        <Modal title="Reminder" onClose={closeLinked}>
          <p className="mb-2 font-medium">{linked.data.text}</p>
          <p className="text-sm text-mu">From {linked.data.creator.name} to {linked.data.recipient.name}</p>
          <p className="text-sm text-mu">{fmtDisplayDateTime(linked.data.remind_at)} · {linked.data.status}</p>
          <div className="mt-4 flex justify-end"><Button onClick={closeLinked}>Close</Button></div>
        </Modal>
      ))}
      <AlertAreaCard />
      {compose && <GmailComposeDialog initial={compose.initial} related={compose.related} simulated={Boolean(gmail.data?.simulated)} onClose={() => setCompose(null)} />}
    </>
  )
}

function InboxItem({ n }: { n: AppNotification }) {
  const body = (
    <>
      <b>{n.title}</b>
      {!n.read && <span className="ml-2 text-xs font-semibold text-ac">New</span>}
      <div className="text-xs text-mu">{n.description} · {fmtDisplayDateTime(n.created_at)}</div>
    </>
  )
  return n.related ? (
    <Link to={relatedPath(n.related)} className="mb-2 block rounded-r border-l-3 border-ac bg-acs px-3 py-2 hover:brightness-95">{body}</Link>
  ) : (
    <div className="mb-2 rounded-r border-l-3 border-bd bg-acs px-3 py-2">{body}</div>
  )
}
