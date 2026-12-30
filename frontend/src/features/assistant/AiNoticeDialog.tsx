import { Button, Modal } from '../../components/ui'
import { useAcceptAiNotice } from '../../hooks/useAi'

// Requirement 4.6: shown once per user before the first AI feature is used. The server refuses AI calls
// until it is accepted.
export function AiNoticeDialog({ mode, onAccepted, onClose }: { mode: 'demo' | 'live'; onAccepted: () => void; onClose: () => void }) {
  const accept = useAcceptAiNotice()

  return (
    <Modal title="Before you use AI features" onClose={onClose}>
      <div className="flex flex-col gap-2 text-sm">
        {mode === 'demo' ? (
          <p>
            AI features are in <strong>demo mode</strong>. Answers are produced on the Tracker server from your data, without any
            outside AI service, and are labelled "Demo output".
          </p>
        ) : (
          <p>
            AI features send the text needed to answer you to an outside AI provider for that one request. Answers are AI generated
            and can be wrong; check them before you rely on them.
          </p>
        )}
        <ul className="list-disc space-y-1 pl-5">
          <li>Only things you are allowed to open are used: your projects, action items, leave, calendar and documents.</li>
          <li>Finance folders are left out unless a Manager turns them on. Leave reasons, attachments, emails, phone numbers and passwords are never sent.</li>
          <li>The Assistant cannot change anything by itself. Suggestions only happen when you confirm them.</li>
          <li>Chats are kept for 90 days, and you can delete them at any time.</li>
        </ul>
      </div>
      <div className="mt-4 flex justify-end gap-2">
        <Button onClick={onClose}>Not now</Button>
        <Button variant="primary" disabled={accept.isPending} onClick={() => accept.mutate(undefined, { onSuccess: onAccepted })}>
          I understand
        </Button>
      </div>
    </Modal>
  )
}
