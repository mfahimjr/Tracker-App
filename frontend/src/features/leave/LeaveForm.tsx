import { useState, type ChangeEvent, type FormEvent, type ReactNode } from 'react'
import { ApiError } from '../../api/client'
import type { LeaveDto, LeaveInput, LeavePeriod, LeaveType } from '../../api/leaves'
import type { UserOption } from '../../api/users'
import { Button, Modal } from '../../components/ui'
import { LEAVE_PERIODS, LEAVE_TYPES } from '../../lib/constants'
import { today } from '../../lib/format'
import { PERIOD_LABEL } from './meta'
import { ATTACHMENT_ACCEPT, attachmentError, splitErrors, type LeaveField, type LeaveFieldErrors } from './leaveFormRules'

interface Props {
  // The application being edited, or undefined for a new one.
  leave?: LeaveDto
  isManager: boolean
  currentUser: UserOption | null
  // Active users (GET /v1/users), for the Applicant and Relief_Person selectors.
  people: UserOption[]
  // Throw the ApiError on failure; its 422 errors are shown beside the fields.
  onSubmit: (input: LeaveInput) => Promise<void>
  onClose: () => void
  // A new application pre-filled from an Assistant draft (tracker-2-phase4-ai 7.1). Never submitted for the user.
  draft?: Partial<Pick<Values, 'type' | 'from' | 'to' | 'period' | 'reason'>>
}

interface Values {
  user_id: string
  type: LeaveType
  from: string
  to: string
  period: LeavePeriod
  reason: string
  relief_user_id: string
  notes: string
}

const CONTROL =
  'mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-tx transition focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40 disabled:opacity-60'

function initialValues(leave: LeaveDto | undefined, currentUserId: number | undefined, draft: Props['draft'] = {}): Values {
  if (leave) {
    return {
      user_id: String(leave.employee?.id ?? ''),
      type: leave.type,
      from: leave.from,
      to: leave.to,
      period: leave.period,
      reason: leave.reason ?? '',
      relief_user_id: leave.relief ? String(leave.relief.id) : '',
      notes: leave.notes ?? '',
    }
  }
  const day = today()
  return { user_id: String(currentUserId ?? ''), type: LEAVE_TYPES[0], from: day, to: day, period: 'Full', reason: '', relief_user_id: '', notes: '', ...draft }
}

// Leave application form for create and edit (spec 14.12, Requirement 2).
export function LeaveForm({ leave, isManager, currentUser, people, onSubmit, onClose, draft }: Props) {
  const [values, setValues] = useState<Values>(() => initialValues(leave, currentUser?.id, draft))
  const [file, setFile] = useState<File | null>(null)
  const [fieldErrors, setFieldErrors] = useState<LeaveFieldErrors>({})
  const [general, setGeneral] = useState<string[]>([])
  const [busy, setBusy] = useState(false)

  // Managers may apply for another active user (2.4). The edit endpoint keeps the applicant.
  const chooseApplicant = isManager && !leave
  const applicantId = leave ? leave.employee?.id : chooseApplicant && values.user_id ? Number(values.user_id) : currentUser?.id
  const halfDay = values.period !== 'Full'

  const applicants = people.length > 0 || !currentUser ? people : [currentUser]
  // The relief person cannot be the applicant (2.10). Keep a stored relief that is no longer listed,
  // so the select shows it and the server reports why it is invalid.
  const reliefPeople = [
    ...people.filter((p) => p.id !== applicantId),
    ...(leave?.relief && !people.some((p) => p.id === leave.relief?.id) ? [leave.relief] : []),
  ]

  function change<K extends keyof Values>(key: K, value: Values[K]) {
    setValues((prev) => {
      const next = { ...prev, [key]: value }
      // AM or PM leave is a single day (2.7), so the end date follows the start date. A start date
      // moved past the end date also pulls the end date along.
      if (next.period !== 'Full' || (next.from && next.to < next.from)) next.to = next.from
      if (key === 'user_id' && next.relief_user_id === value) next.relief_user_id = ''
      return next
    })
    setFieldErrors((prev) => ({ ...prev, [key]: undefined }))
  }

  function pickFile(e: ChangeEvent<HTMLInputElement>) {
    const picked = e.target.files?.[0] ?? null
    const problem = picked ? attachmentError(picked) : null
    if (problem) {
      // Clear the input so the rejected file is not kept by the browser either.
      e.target.value = ''
      setFile(null)
      setFieldErrors((prev) => ({ ...prev, attachment: [problem] }))
      return
    }
    setFile(picked)
    setFieldErrors((prev) => ({ ...prev, attachment: undefined }))
  }

  function localErrors(): LeaveFieldErrors {
    const errors: LeaveFieldErrors = {}
    if (!values.from) errors.from = ['Choose the start date.']
    if (!values.to) errors.to = ['Choose the end date.']
    else if (values.from && values.to < values.from) errors.to = ['The end date cannot be before the start date.']
    const problem = file ? attachmentError(file) : null
    if (problem) errors.attachment = [problem]
    return errors
  }

  async function submit(e: FormEvent) {
    e.preventDefault()
    setGeneral([])
    const local = localErrors()
    setFieldErrors(local)
    if (Object.keys(local).length > 0) return

    const input: LeaveInput = {
      type: values.type,
      period: values.period,
      from: values.from,
      to: values.to,
      reason: values.reason.trim() || null,
      // Only a newly picked file is sent; without one the stored attachment stays.
      attachment: file,
      relief_user_id: values.relief_user_id ? Number(values.relief_user_id) : null,
      notes: values.notes.trim() || null,
      ...(chooseApplicant && values.user_id ? { user_id: Number(values.user_id) } : {}),
    }
    setBusy(true)
    try {
      await onSubmit(input)
    } catch (err) {
      if (err instanceof ApiError) {
        const split = splitErrors(err.errors)
        setFieldErrors(split.fields)
        setGeneral(split.general.length > 0 || Object.keys(split.fields).length > 0 ? split.general : [err.message])
      } else {
        setGeneral(['Something went wrong. Try again.'])
      }
    } finally {
      setBusy(false)
    }
  }

  // Wires a control to its label, hint and error messages.
  const control = (key: LeaveField, hint?: boolean) => {
    const described = [hint ? `leave-${key}-hint` : '', fieldErrors[key]?.length ? `leave-${key}-error` : ''].filter(Boolean)
    return {
      id: `leave-${key}`,
      'aria-invalid': fieldErrors[key]?.length ? true : undefined,
      'aria-describedby': described.length > 0 ? described.join(' ') : undefined,
    }
  }

  const field = (key: LeaveField, label: string, input: ReactNode, hint?: ReactNode) => (
    <div>
      <label htmlFor={`leave-${key}`} className="text-xs font-medium text-mu">{label}</label>
      {input}
      {hint && <p id={`leave-${key}-hint`} className="mt-1 text-xs text-mu">{hint}</p>}
      {fieldErrors[key]?.length ? (
        <div id={`leave-${key}-error`}>
          {fieldErrors[key].map((m) => (
            <p key={m} role="alert" className="mt-1 text-xs text-danger">{m}</p>
          ))}
        </div>
      ) : null}
    </div>
  )

  const currentAttachment = leave?.attachment_name
  const attachmentHint = (
    <>
      PDF, JPG or PNG, up to 5 MB.
      {currentAttachment && !file && <> Current: {currentAttachment}. Choose a file to replace it.</>}
      {file && <> Selected: {file.name}</>}
      {values.type === 'Medical' && !file && !currentAttachment && (
        <> Medical leave can be submitted without it and is marked as awaiting a supporting document.</>
      )}
    </>
  )

  return (
    <Modal title={leave ? 'Edit leave' : 'Apply for leave'} onClose={onClose}>
      <form onSubmit={submit} noValidate className="flex flex-col gap-3">
        {general.length > 0 && (
          <div role="alert" className="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">
            {general.map((m) => <p key={m}>{m}</p>)}
          </div>
        )}

        {chooseApplicant &&
          field(
            'user_id',
            'Applicant',
            <select {...control('user_id')} value={values.user_id} onChange={(e) => change('user_id', e.target.value)} className={CONTROL}>
              {applicants.map((p) => <option key={p.id} value={String(p.id)}>{p.name}</option>)}
            </select>,
          )}

        {field(
          'type',
          'Leave type',
          <select {...control('type')} value={values.type} onChange={(e) => change('type', e.target.value as LeaveType)} className={CONTROL}>
            {LEAVE_TYPES.map((t) => <option key={t} value={t}>{t}</option>)}
          </select>,
        )}

        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          {field(
            'from',
            'Start date',
            <input {...control('from')} type="date" value={values.from} onChange={(e) => change('from', e.target.value)} className={CONTROL} />,
          )}
          {field(
            'to',
            'End date',
            <input
              {...control('to', halfDay)}
              type="date"
              value={values.to}
              min={values.from || undefined}
              disabled={halfDay}
              onChange={(e) => change('to', e.target.value)}
              className={CONTROL}
            />,
            halfDay ? 'AM and PM leave is a single day.' : undefined,
          )}
          {field(
            'period',
            'Period',
            <select {...control('period')} value={values.period} onChange={(e) => change('period', e.target.value as LeavePeriod)} className={CONTROL}>
              {LEAVE_PERIODS.map((p) => <option key={p} value={p}>{PERIOD_LABEL[p]}</option>)}
            </select>,
          )}
        </div>

        {field(
          'reason',
          'Reason',
          <textarea {...control('reason')} rows={3} value={values.reason} onChange={(e) => change('reason', e.target.value)} className={CONTROL} />,
        )}

        {field(
          'attachment',
          'Supporting attachment (optional)',
          <input {...control('attachment', true)} type="file" accept={ATTACHMENT_ACCEPT} onChange={pickFile} className="mt-1 block w-full rounded-lg text-sm text-tx focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ac" />,
          attachmentHint,
        )}

        {field(
          'relief_user_id',
          'Relief person (optional)',
          <select
            {...control('relief_user_id')}
            value={values.relief_user_id}
            onChange={(e) => change('relief_user_id', e.target.value)}
            className={CONTROL}
          >
            <option value="">None</option>
            {reliefPeople.map((p) => <option key={p.id} value={String(p.id)}>{p.name}</option>)}
          </select>,
        )}

        {field(
          'notes',
          'Notes (optional)',
          <textarea {...control('notes')} rows={2} value={values.notes} onChange={(e) => change('notes', e.target.value)} className={CONTROL} />,
        )}

        <div className="mt-1 flex flex-wrap justify-end gap-2">
          <Button onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" disabled={busy}>
            {leave ? 'Save' : 'Submit'}
          </Button>
        </div>
      </form>
    </Modal>
  )
}
