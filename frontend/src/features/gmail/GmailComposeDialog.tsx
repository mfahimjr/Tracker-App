import { useState, type FormEvent } from 'react'
import { ApiError } from '../../api/client'
import type { GmailSendInput } from '../../api/integrations'
import { Badge, Button, Modal } from '../../components/ui'
import { useSendGmail } from '../../hooks/useIntegrations'

const CONTROL = 'mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-tx focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

interface Props {
  initial: Partial<Pick<GmailSendInput, 'subject' | 'body'>> & { to?: string }
  related?: Pick<GmailSendInput, 'related_type' | 'related_id'>
  simulated: boolean
  onClose: () => void
}

// tracker-2-phase4-integrations 7.1, 7.6 and 7.7: send through the user's Gmail. The server rejects line breaks
// in the address and subject; the same check runs here first so the message is clear.
export function GmailComposeDialog({ initial, related, simulated, onClose }: Props) {
  const send = useSendGmail()
  const [to, setTo] = useState(initial.to ?? '')
  const [subject, setSubject] = useState(initial.subject ?? '')
  const [body, setBody] = useState(initial.body ?? '')
  const [errors, setErrors] = useState<Record<string, string>>({})

  async function submit(e: FormEvent) {
    e.preventDefault()
    const recipients = to.split(/[,;]/).map((s) => s.trim()).filter(Boolean)
    const local: Record<string, string> = {}
    if (recipients.length === 0) local.to = 'Add at least one address.'
    else if (recipients.length > 10) local.to = 'Send to at most 10 addresses.'
    else if (recipients.some((r) => !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(r))) local.to = 'Check the email addresses.'
    if (!subject.trim()) local.subject = 'Add a subject.'
    if (!body.trim()) local.body = 'Write a message.'
    setErrors(local)
    if (Object.keys(local).length) return
    try {
      await send.mutateAsync({ to: recipients, subject: subject.trim(), body, ...related })
      onClose()
    } catch (err) {
      if (err instanceof ApiError) {
        const fromServer = Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k.split('.')[0], v[0]]))
        setErrors(Object.keys(fromServer).length ? fromServer : { form: err.message })
      }
    }
  }

  return (
    <Modal title="Send via Gmail" onClose={onClose}>
      {simulated && <p className="mb-3"><Badge tone="warning">Simulator</Badge> <span className="text-sm text-mu">Nothing is delivered; the send is logged on the server.</span></p>}
      <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
        <div>
          <label htmlFor="gm-to" className="text-xs font-medium text-mu">To (separate several with commas)</label>
          <input id="gm-to" value={to} onChange={(e) => setTo(e.target.value)} className={CONTROL} />
          {errors.to && <p role="alert" className="mt-1 text-xs text-danger">{errors.to}</p>}
        </div>
        <div>
          <label htmlFor="gm-subject" className="text-xs font-medium text-mu">Subject</label>
          <input id="gm-subject" value={subject} maxLength={200} onChange={(e) => setSubject(e.target.value.replace(/[\r\n]/g, ' '))} className={CONTROL} />
          {errors.subject && <p role="alert" className="mt-1 text-xs text-danger">{errors.subject}</p>}
        </div>
        <div>
          <label htmlFor="gm-body" className="text-xs font-medium text-mu">Message</label>
          <textarea id="gm-body" rows={8} maxLength={20000} value={body} onChange={(e) => setBody(e.target.value)} className={CONTROL} />
          {errors.body && <p role="alert" className="mt-1 text-xs text-danger">{errors.body}</p>}
        </div>
        {errors.form && <p role="alert" className="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">{errors.form}</p>}
        <div className="flex justify-end gap-2">
          <Button onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" disabled={send.isPending}>Send</Button>
        </div>
      </form>
    </Modal>
  )
}
