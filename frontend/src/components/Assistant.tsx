import { useState, type FormEvent } from 'react'

interface Message {
  from: 'you' | 'assistant'
  text: string
}

// Floating assistant from the prototype. Replies are mocked until the backend AI endpoint exists (spec 5.11).
export function Assistant() {
  const [open, setOpen] = useState(false)
  const [question, setQuestion] = useState('')
  const [messages, setMessages] = useState<Message[]>([
    { from: 'assistant', text: 'Hi! Ask me anything. The live version answers from the web via the backend.' },
  ])

  function ask(e: FormEvent) {
    e.preventDefault()
    const q = question.trim()
    if (!q) return
    setMessages((m) => [
      ...m,
      { from: 'you', text: q },
      { from: 'assistant', text: 'Mock reply. The live version searches the web through the backend and cites sources.' },
    ])
    setQuestion('')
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
        <div className="assistant-launcher fixed right-4.5 bottom-32 z-20 flex md:bottom-18 h-96 w-[min(320px,calc(100vw-36px))] flex-col overflow-hidden rounded-lg border border-bd bg-card shadow-pop">
          <h3 className="bg-grad-primary px-3 py-2.5 text-sm font-semibold text-white">Tracker Assistant</h3>
          <div className="flex-1 overflow-auto px-3 pt-1 text-sm" aria-live="polite">
            {messages.map((m, i) => (
              <p
                key={i}
                className={`my-1.5 rounded-md px-2.5 py-1.5 ${m.from === 'you' ? 'ml-7 bg-grad-primary text-white' : 'bg-bg'}`}
              >
                {m.text}
              </p>
            ))}
          </div>
          <form onSubmit={ask} className="flex gap-1.5 p-3 pt-2">
            <input
              aria-label="Your question"
              placeholder="Type a question…"
              value={question}
              onChange={(e) => setQuestion(e.target.value)}
              className="min-w-0 flex-1 rounded-md border border-bd bg-card px-2.5 py-2"
            />
            <button type="submit" className="cursor-pointer rounded-md bg-grad-primary px-3 text-white">Send</button>
          </form>
        </div>
      )}
    </>
  )
}
