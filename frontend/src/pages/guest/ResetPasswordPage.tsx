import { useState, type FormEvent } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { authApi } from '../../api/auth'
import { ApiError } from '../../api/client'
import { ErrorBanner, GUEST_SUBMIT, GuestLayout, GuestPassword } from './GuestLayout'

export const RESET_DONE = 'Your password has been reset. Sign in with your new password.'

// Phase 2 completion 25.4 to 25.6. Token and email come from the Reset_Link.
export default function ResetPasswordPage() {
  const [params] = useSearchParams()
  const navigate = useNavigate()
  const token = params.get('token') ?? ''
  const email = params.get('email') ?? ''
  const [password, setPassword] = useState('')
  const [confirmation, setConfirmation] = useState('')
  const [errors, setErrors] = useState<{ password?: string; password_confirmation?: string }>({})
  const [linkError, setLinkError] = useState<string | null>(token && email ? null : 'This password reset link is invalid or has expired.')
  const [error, setError] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    const local: typeof errors = {}
    if (!password) local.password = 'Enter a new password.'
    else if (password.length < 8) local.password = 'Use at least 8 characters.'
    if (password && password !== confirmation) local.password_confirmation = 'The passwords do not match.'
    setErrors(local)
    if (local.password || local.password_confirmation) return

    setSubmitting(true)
    try {
      await authApi.resetPassword({ token, email, password, password_confirmation: confirmation })
      navigate('/login', { replace: true, state: { notice: RESET_DONE } })
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) {
        if (err.errors.token) setLinkError(err.errors.token[0])
        else setErrors({ password: err.errors.password?.[0], password_confirmation: err.errors.password_confirmation?.[0] })
      } else {
        setError('Could not reset your password. Try again.')
      }
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <GuestLayout>
      <h2 className="text-2xl font-bold tracking-tight">Choose a new password</h2>
      {linkError ? (
        <>
          <p role="alert" className="mt-4 rounded-lg bg-s2/10 px-3 py-3 text-sm text-s2">{linkError}</p>
          <p className="mt-4 text-sm"><Link to="/forgot-password" className="text-ac hover:underline">Request a new reset link</Link></p>
        </>
      ) : (
        <form onSubmit={onSubmit} noValidate>
          <p className="mt-1 mb-3 text-sm text-mu">For {email}. Use 8 to 72 characters.</p>
          <GuestPassword id="password" label="New password" value={password} onChange={setPassword} error={errors.password} />
          <GuestPassword id="password_confirmation" label="Confirm new password" value={confirmation} onChange={setConfirmation} error={errors.password_confirmation} />
          <div className="mt-5">
            {error && <ErrorBanner>{error}</ErrorBanner>}
            <button type="submit" disabled={submitting} className={GUEST_SUBMIT}>{submitting ? 'Saving…' : 'Reset password'}</button>
          </div>
        </form>
      )}
      <p className="mt-6 text-center text-sm"><Link to="/login" className="text-ac hover:underline">Back to sign in</Link></p>
    </GuestLayout>
  )
}
