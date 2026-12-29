import { useEffect, useRef, useState, type FormEvent } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { History, Plus, Trash2, X } from 'lucide-react'
import { Link } from 'react-router-dom'
import { ApiError } from '../api/client'
import { assistantApi, type ChatMessage } from '../api/ai'
import { AiNoticeDialog } from '../features/assistant/AiNoticeDialog'
import { ProposalCard } from '../features/assistant/ProposalCard'
import { SafeText } from '../features/assistant/SafeText'
import { useFeedback } from '../feedback/useFeedback'
import { useAiNotice, useAiStatus, useConversation, useConversations, useDeleteConversation } from '../hooks/useAi'
import { fmtRelative } from '../lib/displayTime'

const WELCOME = 'Hi! Ask me about your projects, action items, leave, calendar or documents. I can also prepare reminders and action items for you to confirm.'

// Floating assistant (preserved: button, welcome message, conversation view). tracker-2-phase4-ai,
// requirements 5.4, 5.6 and 7.5: real replies, history, new chat, delete, loading and error states,
// Proposal cards, and a "Demo output" label in demo mode. Hidden when a Manager turns AI off.
export function Assistant() {
  const ai = useAiStatus()
  const qc = useQueryClient()
  const { confirm } = useFeedback()
  const [open, setOpen] = useState(false)
  const [showHistory, setShowHistory] = useState(false)
  const [question, setQuestion] = useState('')
  const [conversationId, setConversationId] = useState<number | null>(null)
  const [pending, setPending] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [noticeOpen, setNoticeOpen] = useState(false)
  const notice = useAiNotice(open && ai.enabled)
  const conversation = useConversation(conversationId)
  const history = useConversations(open && showHistory && Boolean(notice.data?.accepted_at))
  const remove = useDeleteConversation()
  const endRef = useRef<HTMLDivElement>(null)

  const messages: ChatMessage[] = conversationId ? conversation.data?.messages ?? [] : []

  useEffect(() => {
    endRef.current?.scrollIntoView?.({ block: 'end' })
  }, [messages.length, pending])

  if (!ai.enabled) return null

  async function ask(e: FormEvent) {
    e.preventDefault()
    const q = question.trim()
    if (!q || pending) return
    if (!notice.data?.accepted_at) {
      setNoticeOpen(true)
      return
    }
    setError(null)
    setPending(q)
    setQuestion('')
    try {
      const id = conversationId ?? (await assistantApi.create()).id
      setConversationId(id)
      await assistantApi.send(id, q)
      await Promise.all([qc.invalidateQueries({ queryKey: ['assistant-conversation', id] }), qc.invalidateQueries({ queryKey: ['assistant-conversations'] })])
    } catch (err) {
      // The question goes back into the input, so nothing typed is lost (design, Error Handling).
      setQuestion(q)
      setError(err instanceof ApiError ? err.message : 'The Assistant could not answer. Try again.')
    } finally {
      setPending(null)
    }
  }

  function proposalChanged() {
    if (conversationId) void qc.invalidateQueries({ queryKey: ['assistant-conversation', conversationId] })
  }

  function newChat() {
    setConversationId(null)
    setShowHistory(false)
    setError(null)
  }

  return (
    <>
      <button
        type="button"
        onClick={() => setOpen((o) => !o)}
        aria-expanded={open}
        className="assistant-launcher fixed right-4.5 bottom-18 z-20 md:bottom-4.5 h-11 cursor-pointer rounded-full bg-grad-primary px-4.5 font-medium text-white shadow-pop"
      >
        Assistant
      </button>
      {open && (
        <div
          role="dialog"
          aria-label="Tracker Assistant"
          className="assistant-launcher fixed right-4.5 bottom-32 z-20 flex md:bottom-18 h-[min(34rem,calc(100vh-10rem))] w-[min(380px,calc(100vw-36px))] flex-col overflow-hidden rounded-lg border border-bd bg-card shadow-pop"
        >
          <div className="flex items-center justify-between gap-2 bg-grad-primary px-3 py-2 text-white">
            <h3 className="text-sm font-semibold">Tracker Assistant</h3>
            <div className="flex items-center gap-1">
              {ai.mode === 'demo' && <span className="rounded bg-white/20 px-1.5 py-0.5 text-[10px] font-semibold uppercase">Demo</span>}
              <button type="button" aria-label="New chat" onClick={newChat} className="cursor-pointer rounded p-1 hover:bg-white/20"><Plus className="size-4" /></button>
              <button type="button" aria-label="Chat history" aria-pressed={showHistory} onClick={() => setShowHistory((s) => !s)} className="cursor-pointer rounded p-1 hover:bg-white/20"><History className="size-4" /></button>
              <button type="button" aria-label="Close Assistant" onClick={() => setOpen(false)} className="cursor-pointer rounded p-1 hover:bg-white/20"><X className="size-4" /></button>
            </div>
          </div>

          {showHistory ? (
            <div className="flex-1 overflow-auto p-2 text-sm">
              {history.isPending && <p className="p-2 text-mu">Loading…</p>}
              {history.data?.length === 0 && <p className="p-2 text-mu">No saved chats yet. Chats are kept for 90 days.</p>}
              <ul>
                {history.data?.map((c) => (
                  <li key={c.id} className="flex items-center justify-between gap-1 rounded-md hover:bg-acs">
                    <button type="button" onClick={() => { setConversationId(c.id); setShowHistory(false) }} className="min-w-0 flex-1 cursor-pointer px-2 py-1.5 text-left">
                      <span className="block truncate">{c.title}</span>
                      <span className="text-xs text-mu">{fmtRelative(c.updated_at)}</span>
                    </button>
                    <button
                      type="button"
                      aria-label={`Delete chat ${c.title}`}
                      onClick={async () => {
                        if (!(await confirm(`Delete the chat "${c.title}"?`))) return
                        remove.mutate(c.id, { onSuccess: () => c.id === conversationId && setConversationId(null) })
                      }}
                      className="cursor-pointer rounded p-1.5 text-mu hover:text-danger"
                    >
                      <Trash2 className="size-4" />
                    </button>
                  </li>
                ))}
              </ul>
            </div>
          ) : (
            <div className="flex-1 overflow-auto px-3 pt-1 text-sm" aria-live="polite">
              <p className="my-1.5 rounded-md bg-bg px-2.5 py-1.5">{WELCOME}</p>
              {conversationId && conversation.isPending && <p className="my-1.5 text-mu">Loading the chat…</p>}
              {messages.map((m) =>
                m.role === 'user' ? (
                  <p key={m.id} className="my-1.5 ml-7 rounded-md bg-grad-primary px-2.5 py-1.5 whitespace-pre-line text-white">{m.content}</p>
                ) : (
                  <div key={m.id} className="my-1.5 flex flex-col gap-1.5">
                    <div className="rounded-md bg-bg px-2.5 py-1.5">
                      <SafeText text={m.content} />
                      {m.citations.length > 0 && (
                        <ul className="mt-1.5 border-t border-bd pt-1 text-xs text-mu" aria-label="Sources">
                          {m.citations.map((c) => (
                            <li key={`${c.n}-${c.chunk_id}`}>
                              [{c.n}] <Link to={`/directories?folder=${c.folder_id}`} className="text-ac hover:underline">{c.name}</Link> · {c.folder_path.join(' / ')}
                            </li>
                          ))}
                        </ul>
                      )}
                      <p className="mt-1 text-[10px] tracking-wide text-mu uppercase">{m.demo ? 'Demo output' : 'AI generated · check before relying on it'}</p>
                    </div>
                    {m.proposals?.map((p) => <ProposalCard key={p.id} proposal={p} onChange={proposalChanged} />)}
                  </div>
                ),
              )}
              {pending && (
                <>
                  <p className="my-1.5 ml-7 rounded-md bg-grad-primary px-2.5 py-1.5 whitespace-pre-line text-white">{pending}</p>
                  <p className="my-1.5 rounded-md bg-bg px-2.5 py-1.5 text-mu" role="status">Thinking…</p>
                </>
              )}
              {error && <p role="alert" className="my-1.5 rounded-md bg-danger/10 px-2.5 py-1.5 text-danger">{error}</p>}
              <div ref={endRef} />
            </div>
          )}

          <form onSubmit={ask} className="flex gap-1.5 p-3 pt-2">
            <input
              aria-label="Your question"
              placeholder="Type a question…"
              value={question}
              maxLength={4000}
              onChange={(e) => setQuestion(e.target.value)}
              className="min-w-0 flex-1 rounded-md border border-bd bg-card px-2.5 py-2"
            />
            <button type="submit" disabled={Boolean(pending)} className="cursor-pointer rounded-md bg-grad-primary px-3 text-white disabled:opacity-60">Send</button>
          </form>
        </div>
      )}
      {noticeOpen && (
        <AiNoticeDialog
          mode={ai.mode}
          onClose={() => setNoticeOpen(false)}
          onAccepted={() => {
            setNoticeOpen(false)
            void notice.refetch()
          }}
        />
      )}
    </>
  )
}
