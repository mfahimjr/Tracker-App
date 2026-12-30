import { useState, type FormEvent } from 'react'
import { ApiError } from '../api/client'
import { Button, Modal } from './ui'

export type FormValue = string | number | boolean | number[] | File | null
export type FormValues = Record<string, FormValue>

export interface FieldDef {
  key: string
  label: string
  type?: 'text' | 'email' | 'password' | 'date' | 'number' | 'datetime' | 'area' | 'select' | 'check' | 'file' | 'stages'
  options?: readonly string[]
  // Select choices with a value different from the label (for example user ids).
  choices?: readonly { value: string; label: string }[]
  // Stage options for type "stages": index into the status list.
  stageOptions?: readonly string[]
}

interface Props {
  title: string
  fields: FieldDef[]
  initial?: Partial<FormValues>
  submitLabel?: string
  // Return an error message to keep the dialog open, or nothing to let the caller close it.
  onSubmit: (values: FormValues) => string | void | Promise<string | void>
  onClose: () => void
}

function defaultFor(f: FieldDef): FormValue {
  if (f.type === 'check') return false
  if (f.type === 'stages') return Array.from({ length: f.stageOptions?.length ?? 0 }, () => 4)
  if (f.type === 'select') return f.choices?.[0]?.value ?? f.options?.[0] ?? ''
  if (f.type === 'file') return null
  if (f.type === 'number') return 0
  return ''
}

export function FormDialog({ title, fields, initial = {}, submitLabel = 'Save', onSubmit, onClose }: Props) {
  const [values, setValues] = useState<FormValues>(() => {
    const v: FormValues = {}
    for (const f of fields) v[f.key] = initial[f.key] ?? defaultFor(f)
    return v
  })
  const [error, setError] = useState<string | null>(null)
  // Laravel 422 messages keyed by field (spec 10.9). Nested keys such as stages.3 map to their parent field.
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({})
  const [busy, setBusy] = useState(false)

  function set(key: string, value: FormValue) {
    setValues((v) => ({ ...v, [key]: value }))
  }

  async function submit(e: FormEvent) {
    e.preventDefault()
    setError(null)
    setFieldErrors({})
    setBusy(true)
    try {
      const message = await onSubmit(values)
      if (message) setError(message)
    } catch (err) {
      if (err instanceof ApiError) {
        setFieldErrors(err.errors)
        if (Object.keys(err.errors).length === 0) setError(err.message)
      } else {
        setError('Something went wrong. Try again.')
      }
    } finally {
      setBusy(false)
    }
  }

  const errorsFor = (key: string) =>
    Object.entries(fieldErrors)
      .filter(([k]) => k === key || k.startsWith(key + '.'))
      .flatMap(([, msgs]) => msgs)
  return (
    <Modal title={title} onClose={onClose}>
      <form onSubmit={submit} className="flex flex-col gap-3">
        {fields.map((f) => (
          <Field key={f.key} field={f} value={values[f.key]} errors={errorsFor(f.key)} onChange={(v) => set(f.key, v)} />
        ))}
        {error && (
          <p role="alert" className="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">
            {error}
          </p>
        )}
        <div className="mt-1 flex justify-end gap-2">
          <Button onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" disabled={busy}>
            {submitLabel}
          </Button>
        </div>
      </form>
    </Modal>
  )
}

interface FieldProps {
  field: FieldDef
  value: FormValue | undefined
  errors: string[]
  onChange: (v: FormValue) => void
}

const CONTROL = 'mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-tx transition focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

function Field(props: FieldProps) {
  return (
    <div>
      <FieldControl {...props} />
      {props.errors.map((m) => (
        <p key={m} role="alert" className="mt-1 text-xs text-danger">{m}</p>
      ))}
    </div>
  )
}

function FieldControl({
  field,
  value,
  onChange,
}: {
  field: FieldDef
  value: FormValue | undefined
  onChange: (v: FormValue) => void
}) {
  const id = `field-${field.key}`
  const label = <label htmlFor={id} className="text-xs font-medium text-mu">{field.label}</label>

  if (field.type === 'check') {
    return (
      <label className="flex items-center gap-2 text-sm">
        <input id={id} type="checkbox" checked={Boolean(value)} onChange={(e) => onChange(e.target.checked)} />
        {field.label}
      </label>
    )
  }

  if (field.type === 'stages') {
    const list = Array.isArray(value) ? value : []
    return (
      <fieldset>
        <legend className="text-xs font-medium text-mu">{field.label}</legend>
        <div className="grid grid-cols-1 gap-x-3 sm:grid-cols-2">
          {(field.stageOptions ?? []).map((name, i) => (
            <div key={name}>
              <label htmlFor={`${id}-${i}`} className="text-xs text-mu">{name}</label>
              <select
                id={`${id}-${i}`}
                value={list[i] ?? 4}
                onChange={(e) => {
                  const next = [...list]
                  next[i] = Number(e.target.value)
                  onChange(next)
                }}
                className={CONTROL}
              >
                {(field.options ?? []).map((s, j) => (
                  <option key={s} value={j}>{s}</option>
                ))}
              </select>
            </div>
          ))}
        </div>
      </fieldset>
    )
  }

  if (field.type === 'select') {
    return (
      <div>
        {label}
        <select id={id} value={String(value ?? '')} onChange={(e) => onChange(e.target.value)} className={CONTROL}>
          {field.choices?.map((c) => <option key={c.value} value={c.value}>{c.label}</option>) ??
            (field.options ?? []).map((o) => <option key={o} value={o}>{o}</option>)}
        </select>
      </div>
    )
  }

  if (field.type === 'area') {
    return (
      <div>
        {label}
        <textarea id={id} rows={3} value={String(value ?? '')} onChange={(e) => onChange(e.target.value)} className={CONTROL} />
      </div>
    )
  }

  if (field.type === 'file') {
    return (
      <div>
        {label}
        <input
          id={id}
          type="file"
          onChange={(e) => onChange(e.target.files?.[0] ?? null)}
          className="mt-1 block w-full text-sm"
        />
        {typeof value === 'string' && value && <p className="mt-1 text-xs text-mu">Current: {value}</p>}
        {value instanceof File && <p className="mt-1 text-xs text-mu">Selected: {value.name}</p>}
      </div>
    )
  }

  const inputType = field.type === 'datetime' ? 'datetime-local' : field.type ?? 'text'
  return (
    <div>
      {label}
      <input
        id={id}
        type={inputType}
        value={String(value ?? '')}
        onChange={(e) => onChange(field.type === 'number' ? Number(e.target.value) : e.target.value)}
        className={CONTROL}
      />
    </div>
  )
}
