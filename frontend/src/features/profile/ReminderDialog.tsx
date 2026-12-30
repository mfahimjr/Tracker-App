import { FormDialog, type FieldDef } from '../../components/FormDialog'
import type { Reminder } from '../../api/reminders'
import { useSaveReminder } from '../../hooks/useReminders'
import { useUserOptions } from '../../hooks/useUserOptions'
import { toDisplayLocal } from '../../lib/displayTime'
import { useMe } from '../../store/useMe'

interface Props {
  reminder?: Reminder
  // Prefilled date (yyyy-mm-dd) from the calendar's New reminder action.
  date?: string
  onClose: () => void
}

// Set or edit a reminder (phase 2 completion 11.3 to 11.5). Times are Malaysian wall-clock time.
export function ReminderDialog({ reminder, date, onClose }: Props) {
  const me = useMe()
  const canRemindOthers = me.abilities?.remind_others ?? false
  const users = useUserOptions()
  const save = useSaveReminder()

  const fields: FieldDef[] = [
    { key: 'text', label: 'Reminder', type: 'area' },
    ...(canRemindOthers
      ? [{ key: 'recipient_id', label: 'Send to', type: 'select' as const, choices: (users.data ?? []).map((u) => ({ value: String(u.id), label: u.id === me.id ? `${u.name} (me)` : u.name })) }]
      : []),
    { key: 'remind_at', label: 'When (Malaysia time)', type: 'datetime' },
    { key: 'send_email', label: 'Also send by email', type: 'check' },
  ]

  return (
    <FormDialog
      title={reminder ? 'Edit reminder' : 'Set reminder'}
      fields={fields}
      initial={
        reminder
          ? { text: reminder.text, recipient_id: String(reminder.recipient.id), remind_at: toDisplayLocal(reminder.remind_at), send_email: reminder.send_email }
          : { recipient_id: String(me.id), remind_at: date ? `${date}T09:00` : '', send_email: false }
      }
      submitLabel={reminder ? 'Save reminder' : 'Set reminder'}
      onSubmit={async (values) => {
        const text = String(values.text ?? '').trim()
        if (!text) return 'Enter the reminder text.'
        if (!values.remind_at) return 'Choose the date and time.'
        await save.mutateAsync({
          id: reminder?.id,
          input: {
            text,
            recipient_id: canRemindOthers ? Number(values.recipient_id) : me.id,
            remind_at: String(values.remind_at),
            send_email: Boolean(values.send_email),
          },
        })
        onClose()
      }}
      onClose={onClose}
    />
  )
}
