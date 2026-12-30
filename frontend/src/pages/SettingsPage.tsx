import { useRef, useState, type FormEvent, type ReactNode } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ApiError } from '../api/client'
import { invitationsApi, type Invitation } from '../api/invitations'
import { profileApi } from '../api/profile'
import { useAuth } from '../auth/useAuth'
import { FormDialog } from '../components/FormDialog'
import { TabPanel, TabSwitcher } from '../components/TabSwitcher'
import { Badge, Button, Card, EmptyState, ErrorState, Skeleton, TableScroll, td, th } from '../components/ui'
import { useFeedback } from '../feedback/useFeedback'
import { Avatar } from '../components/Avatar'
import { AiSettingsPanel } from '../features/assistant/AiSettingsPanel'
import { GmailConnectCard } from '../features/gmail/GmailConnectCard'
import { NotificationPreferences } from '../features/profile/NotificationPreferences'
import { useProfileActions } from '../features/profile/useProfileActions'
import { errorMessage } from '../hooks/useProjects'
import { useTabParam } from '../hooks/useTabParam'
import { fmtDisplayDateTime } from '../lib/displayTime'
import { ThemeSwitcher } from '../layout/ThemeSwitcher'
import { useMe } from '../store/useMe'

const TAB_KEYS = ['personal', 'appearance', 'security', 'notifications', 'email', 'invitations', 'ai'] as const
type TabKey = (typeof TAB_KEYS)[number]

const INPUT = 'mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-tx transition focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

// Phase 2 completion, Requirement 6. Edits the same server data as the Profile page.
export default function SettingsPage() {
  const me = useMe()
  const canInvite = me.abilities?.manage_invitations ?? false
  const tabs = [
    { key: 'personal' as const, label: 'Personal information' },
    { key: 'appearance' as const, label: 'Appearance' },
    { key: 'security' as const, label: 'Security' },
    { key: 'notifications' as const, label: 'Notification preferences' },
    // tracker-2-phase4-integrations 6.8.
    { key: 'email' as const, label: 'Email (Gmail)' },
    ...(canInvite ? [{ key: 'invitations' as const, label: 'Invitations' }] : []),
    // tracker-2-phase4-ai 9.4: Managers only.
    ...(me.isManager ? [{ key: 'ai' as const, label: 'AI' }] : []),
  ]
  const [tab, setTab] = useTabParam<TabKey>(tabs.map((t) => t.key), 'personal')

  return (
    <>
      <p className="mb-4 text-sm text-mu">Manage your account, appearance, security and notifications.</p>
      <TabSwitcher id="settings" label="Settings sections" tabs={tabs} selected={tab} onSelect={setTab} />
      <TabPanel tabsId="settings" tabKey={tab}>
        <Card>
          {tab === 'personal' && <PersonalTab />}
          {tab === 'appearance' && (
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <h3 className="text-sm font-semibold">Theme</h3>
                <p className="text-sm text-mu">Light, Dark or follow your system. Saved to your account.</p>
              </div>
              <ThemeSwitcher />
            </div>
          )}
          {tab === 'security' && <SecurityTab />}
          {tab === 'notifications' && <NotificationPreferences />}
          {tab === 'email' && <GmailConnectCard />}
          {tab === 'invitations' && canInvite && <InvitationsTab />}
          {tab === 'ai' && me.isManager && <AiSettingsPanel />}
        </Card>
      </TabPanel>
    </>
  )
}

function Field({ id, label, error, children }: { id: string; label: string; error?: string; children: ReactNode }) {
  return (
    <div className="mb-3">
      <label htmlFor={id} className="text-xs font-medium text-mu">{label}</label>
      {children}
      {error && <p role="alert" className="mt-1 text-xs text-danger">{error}</p>}
    </div>
  )
}

function PersonalTab() {
  const me = useMe()
  const actions = useProfileActions()
  const [values, setValues] = useState({ name: me.name, email: me.email, phone: me.phone ?? '', current_password: '' })
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState<string | null>(null)
  const fileInput = useRef<HTMLInputElement>(null)
  const emailChanged = values.email.trim().toLowerCase() !== me.email

  async function submit(e?: FormEvent) {
    e?.preventDefault()
    setErrors({})
    setFailure(null)
    if (!values.name.trim()) return setErrors({ name: ['Enter a name.'] })
    setBusy(true)
    try {
      await actions.updateProfile({
        name: values.name.trim(),
        email: values.email.trim(),
        phone: values.phone.trim() || null,
        ...(emailChanged ? { current_password: values.current_password } : {}),
      })
      setValues((v) => ({ ...v, current_password: '' }))
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) setErrors(err.errors)
      else setFailure(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <div className="mb-5 flex flex-wrap items-center gap-3">
        <Avatar name={me.name} photoUrl={me.photoUrl} size="size-14 text-lg" />
        <Button onClick={() => fileInput.current?.click()}>Change photo</Button>
        {me.photoUrl && <Button variant="danger" onClick={() => void actions.removePhoto()}>Remove photo</Button>}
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
      </div>
      <form onSubmit={submit} noValidate className="max-w-md">
        <Field id="s-name" label="Full name" error={errors.name?.[0]}>
          <input id="s-name" value={values.name} onChange={(e) => setValues({ ...values, name: e.target.value })} className={INPUT} />
        </Field>
        <Field id="s-email" label="Email" error={errors.email?.[0]}>
          <input id="s-email" type="email" value={values.email} onChange={(e) => setValues({ ...values, email: e.target.value })} className={INPUT} />
        </Field>
        {emailChanged && (
          <Field id="s-current" label="Current password (needed to change your email)" error={errors.current_password?.[0]}>
            <PasswordInput id="s-current" value={values.current_password} onChange={(v) => setValues({ ...values, current_password: v })} autoComplete="current-password" />
          </Field>
        )}
        <Field id="s-phone" label="Mobile phone" error={errors.phone?.[0]}>
          <input id="s-phone" value={values.phone} onChange={(e) => setValues({ ...values, phone: e.target.value })} className={INPUT} />
        </Field>
        {failure && (
          <p role="alert" className="mb-3 rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">
            {failure} <Button variant="ghost" onClick={() => void submit()}>Retry</Button>
          </p>
        )}
        <Button type="submit" variant="primary" disabled={busy}>{busy ? 'Saving…' : 'Save changes'}</Button>
      </form>
    </>
  )
}

export function PasswordInput({ id, value, onChange, autoComplete }: { id: string; value: string; onChange: (v: string) => void; autoComplete: string }) {
  const [shown, setShown] = useState(false)
  return (
    <div className="relative">
      <input id={id} type={shown ? 'text' : 'password'} autoComplete={autoComplete} value={value} onChange={(e) => onChange(e.target.value)} className={`${INPUT} pr-16`} />
      <button
        type="button"
        onClick={() => setShown((v) => !v)}
        aria-pressed={shown}
        aria-label={shown ? 'Hide password' : 'Show password'}
        className="absolute inset-y-0 right-0 mt-1 cursor-pointer px-3 text-xs font-medium text-mu hover:text-ac"
      >
        {shown ? 'Hide' : 'Show'}
      </button>
    </div>
  )
}

function SecurityTab() {
  const { logout } = useAuth()
  const { toast } = useFeedback()
  const empty = { current_password: '', password: '', password_confirmation: '' }
  const [values, setValues] = useState(empty)
  const [errors, setErrors] = useState<Record<string, string[]>>({})
  const [busy, setBusy] = useState(false)
  const [failure, setFailure] = useState<string | null>(null)

  async function submit(e?: FormEvent) {
    e?.preventDefault()
    setErrors({})
    setFailure(null)
    const local: Record<string, string[]> = {}
    if (!values.current_password) local.current_password = ['Enter your current password.']
    if (values.password.length < 8) local.password = ['Use at least 8 characters.']
    else if (values.password !== values.password_confirmation) local.password_confirmation = ['The passwords do not match.']
    if (Object.keys(local).length) return setErrors(local)

    setBusy(true)
    try {
      await profileApi.changePassword(values)
      setValues(empty)
      toast('Password changed. Your other sessions were signed out.')
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) setErrors(err.errors)
      else setFailure(errorMessage(err))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <form onSubmit={submit} noValidate className="max-w-md">
        <h3 className="mb-3 text-sm font-semibold">Change password</h3>
        <Field id="p-current" label="Current password" error={errors.current_password?.[0]}>
          <PasswordInput id="p-current" value={values.current_password} onChange={(v) => setValues({ ...values, current_password: v })} autoComplete="current-password" />
        </Field>
        <Field id="p-new" label="New password (8 to 72 characters)" error={errors.password?.[0]}>
          <PasswordInput id="p-new" value={values.password} onChange={(v) => setValues({ ...values, password: v })} autoComplete="new-password" />
        </Field>
        <Field id="p-confirm" label="Confirm new password" error={errors.password_confirmation?.[0]}>
          <PasswordInput id="p-confirm" value={values.password_confirmation} onChange={(v) => setValues({ ...values, password_confirmation: v })} autoComplete="new-password" />
        </Field>
        {failure && (
          <p role="alert" className="mb-3 rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">
            {failure} <Button variant="ghost" onClick={() => void submit()}>Retry</Button>
          </p>
        )}
        <Button type="submit" variant="primary" disabled={busy}>{busy ? 'Changing…' : 'Change password'}</Button>
      </form>
      <div className="mt-6 flex items-center justify-between gap-2 border-t border-bd pt-4">
        <div>
          <h3 className="text-sm font-semibold">Sign out</h3>
          <p className="text-sm text-mu">End your session on this device.</p>
        </div>
        <Button variant="danger" onClick={() => void logout()}>Sign out</Button>
      </div>
    </>
  )
}

const STATUS_TONE = { Pending: 'info', Expired: 'warning', Accepted: 'success', Revoked: 'neutral' } as const

function InvitationsTab() {
  const { toast, confirm } = useFeedback()
  const list = useQuery({ queryKey: ['invitations'], queryFn: invitationsApi.list })
  const [inviting, setInviting] = useState(false)

  async function act(fn: () => Promise<Invitation>, message: string) {
    try {
      await fn()
      toast(message)
      await list.refetch()
    } catch (e) {
      toast(errorMessage(e))
    }
  }

  return (
    <>
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 className="text-sm font-semibold">Invitations</h3>
          <p className="text-sm text-mu">Accounts are by invitation only. Links expire after 72 hours.</p>
        </div>
        <Button variant="primary" onClick={() => setInviting(true)}>Invite person</Button>
      </div>
      {list.isPending && <Skeleton className="h-24" />}
      {list.isError && <ErrorState onRetry={() => list.refetch()} />}
      {list.data?.length === 0 && <EmptyState title="No open invitations" message="Invite colleagues by email with a name and role." />}
      {list.data && list.data.length > 0 && (
        <TableScroll>
          <table className="w-full min-w-160 border-collapse">
            <thead>
              <tr>{['Name', 'Email', 'Role', 'Invited by', 'Expires', 'Status', ''].map((h) => <th key={h} className={th}>{h}</th>)}</tr>
            </thead>
            <tbody>
              {list.data.map((i) => (
                <tr key={i.id}>
                  <td className={td}>{i.name}</td>
                  <td className={td}>{i.email}</td>
                  <td className={td}>{i.role}</td>
                  <td className={td}>{i.invited_by?.name ?? '-'}</td>
                  <td className={td + ' whitespace-nowrap'}>{fmtDisplayDateTime(i.expires_at)}</td>
                  <td className={td}><Badge tone={STATUS_TONE[i.status]}>{i.status}</Badge></td>
                  <td className={td + ' whitespace-nowrap'}>
                    <Button variant="ghost" onClick={() => void act(() => invitationsApi.resend(i.id), `Invitation resent to ${i.email}`)}>Resend</Button>
                    <Button
                      variant="danger"
                      onClick={async () => {
                        if (await confirm(`Revoke the invitation for ${i.email}?`)) void act(() => invitationsApi.revoke(i.id), 'Invitation revoked')
                      }}
                    >
                      Revoke
                    </Button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </TableScroll>
      )}
      {inviting && (
        <FormDialog
          title="Invite person"
          submitLabel="Send invitation"
          fields={[
            { key: 'name', label: 'Name' },
            { key: 'email', label: 'Email', type: 'email' },
            { key: 'role', label: 'Role', type: 'select', options: ['Staff', 'Admin'] },
          ]}
          initial={{ role: 'Staff' }}
          onSubmit={async (v) => {
            if (!String(v.name ?? '').trim()) return 'Enter a name.'
            if (!String(v.email ?? '').trim()) return 'Enter an email.'
            const created = await invitationsApi.create({ name: String(v.name).trim(), email: String(v.email).trim(), role: v.role as 'Admin' | 'Staff' })
            toast(`Invitation sent to ${created.email}`)
            setInviting(false)
            await list.refetch()
          }}
          onClose={() => setInviting(false)}
        />
      )}
    </>
  )
}
