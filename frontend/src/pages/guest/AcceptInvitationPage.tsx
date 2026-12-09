import { useState, type FormEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { authApi } from '../../api/auth'
import { ApiError } from '../../api/client'
import { useAuth } from '../../auth/useAuth'
import { fmtDisplayDateTime } from '../../lib/displayTime'
import { ErrorBanner, FieldError, GUEST_INPUT, GUEST_SUBMIT, GuestLayout, GuestPassword } from './GuestLayout'

// Phase 2 completion 25.7 to 25.9: the invitee sets a password and lands on the Dashboard.
export default function AcceptInvitationPage() {
  const { token = '' } = useParams()
  const navigate = useNavigate()
  const { setUser } = useAuth()
  const invitation = useQuery({ queryKey: ['invitation', token], queryFn: () => authApi.invitation(token), retry: false })
  const [name, setName] = useState<string | null>(null)
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [errors, setErrors] = useState<Record<string, string | undefined>>({})
  const [error, setError] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)

  const invite = invitation.data?.data
  const shownName = name ?? invite?.name ?? ''

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    const local: Record<string, string> = {}
    if (!shownName.trim()) local.name = 'Enter your name.'
    if (!password) local.password = 'Choose a password.'
    else if (password.length < 8) local.password = 'Use at least 8 characters.'
    if (password && password !== confirmation) local.password_confirmation = 'The passwords do not match.'
    setErrors(local)
    if (Object.keys(local).length) return

    setSubmitting(true)
    try {
      const { data } = await authApi.acceptInvitation(token, { name: shownName.trim(), password, password_confirmation: confirmation })
      setUser(data)
      navigate('/', { replace: true })
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) setErrors({ name: err.errors.name?.[0], password: err.errors.password?.[0] })
      else if (err instanceof ApiError) setError(err.message)
      else setError('Could not create your account. Try again.')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <GuestLayout>
      <h2 className="text-2xl font-bold tracking-tight">Join Tracker</h2>
      {invitation.isPending && <p className="mt-4 text-sm text-mu">Checking your invitation…</p>}
      {invitation.isError && (
        <>
          <p role="alert" className="mt-4 rounded-lg bg-s2/10 px-3 py-3 text-sm text-s2">
            {invitation.error instanceof ApiError ? invitation.error.message : 'This invitation link is invalid or has expired.'}
          </p>
          <p className="mt-4 text-sm"><Link to="/login" className="text-ac hover:underline">Go to sign in</Link></p>
        </>
      )}
      {invite && (
        <form onSubmit={onSubmit} noValidate>
          <p className="mt-1 mb-5 text-sm text-mu">
            You are invited as <b>{invite.role}</b> with {invite.email}. The link expires {fmtDisplayDateTime(invite.expires_at)}.
          </p>
          <label htmlFor="name" className="text-sm font-medium">Your name</label>
          <input id="name" value={shownName} onChange={(e) => setName(e.target.value)} autoComplete="name" className={GUEST_INPUT} aria-invalid={!!errors.name} />
          <FieldError id="name-error" message={errors.name} />
          <GuestPassword id="password" label="Password" value={password} onChange={setPassword} error={errors.password} />
          <GuestPassword id="password_confirmation" label="Confirm password" value={confirmation} onChange={setConfirmation} error={errors.password_confirmation} />
          <div className="mt-5">
            {error && <ErrorBanner>{error}</ErrorBanner>}
            <button type="submit" disabled={submitting} className={GUEST_SUBMIT}>{submitting ? 'Creating account…' : 'Create account'}</button>
          </div>
        </form>
      )}
    </GuestLayout>
  )
}
