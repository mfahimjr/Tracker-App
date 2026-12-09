import { useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { authApi } from '../../api/auth'
import { ApiError } from '../../api/client'
import { ErrorBanner, FieldError, GUEST_INPUT, GUEST_SUBMIT, GuestLayout } from './GuestLayout'

// Phase 2 completion 25.3: the same confirmation whatever the email.
export default function ForgotPasswordPage() {
  const [email, setEmail] = useState('')
  const [fieldError, setFieldError] = useState<string | undefined>()
  const [error, setError] = useState<string | null>(null)
  const [sent, setSent] = useState<string | null>(null)
  const [submitting, setSubmitting] = useState(false)

  async function onSubmit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    if (!email.trim()) return setFieldError('Email is required.')
    setFieldError(undefined)
    setSubmitting(true)
    try {
      setSent((await authApi.forgotPassword(email.trim())).message)
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) setFieldError(err.errors.email?.[0] ?? err.message)
      else if (err instanceof ApiError && err.status === 429) setError('Too many requests. Wait a minute and try again.')
      else setError('Could not send the link. Try again.')
    } finally {
      setSubmitting(false)
    }
  }

  return (
    <GuestLayout>
      <h2 className="text-2xl font-bold tracking-tight">Forgot your password?</h2>
      {sent ? (
        <>
          <p role="status" className="mt-4 rounded-lg bg-acs px-3 py-3 text-sm">{sent}</p>
          <p className="mt-3 text-sm text-mu">The link works once and expires after 60 minutes.</p>
        </>
      ) : (
        <form onSubmit={onSubmit} noValidate>
          <p className="mt-1 mb-7 text-sm text-mu">Enter your work email and we will send you a reset link.</p>
          <label htmlFor="email" className="text-sm font-medium">Email</label>
          <input
            id="email"
            type="email"
            autoComplete="username"
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            aria-invalid={!!fieldError}
            aria-describedby={fieldError ? 'email-error' : undefined}
            className={GUEST_INPUT}
          />
          <FieldError id="email-error" message={fieldError} />
          <div className="mt-5">
            {error && <ErrorBanner>{error}</ErrorBanner>}
            <button type="submit" disabled={submitting} className={GUEST_SUBMIT}>{submitting ? 'Sending…' : 'Send reset link'}</button>
          </div>
        </form>
      )}
      <p className="mt-6 text-center text-sm"><Link to="/login" className="text-ac hover:underline">Back to sign in</Link></p>
    </GuestLayout>
  )
}
