import { useState, type FormEvent } from 'react'
import { ApiError } from '../../api/client'
import type { DocumentDto } from '../../api/directories'
import { Button, Modal } from '../../components/ui'
import { useUpdateDocument } from '../../hooks/useDirectories'
import { useProjects } from '../../hooks/useProjects'
import { TagInput } from './TagInput'

const CONTROL = 'mt-1 w-full rounded-lg border border-bd bg-card px-3 py-2 text-tx focus:border-ac focus:outline-2 focus:outline-offset-1 focus:outline-ac/40'

// Name, description, tags and project (requirements 6.1, 6.3). The server checks the name rules and uniqueness.
export function EditDocumentDialog({ doc, onClose }: { doc: DocumentDto; onClose: () => void }) {
  const update = useUpdateDocument()
  const [name, setName] = useState(doc.name)
  const [description, setDescription] = useState(doc.description ?? '')
  const [tags, setTags] = useState(doc.tags)
  const [projectId, setProjectId] = useState(doc.project_id ? String(doc.project_id) : '')
  const projects = useProjects({ per_page: 100, sort: 'name' })
  const [errors, setErrors] = useState<Record<string, string[]>>({})

  async function submit(e: FormEvent) {
    e.preventDefault()
    setErrors({})
    if (!name.trim()) return setErrors({ name: ['Enter a file name.'] })
    try {
      await update.mutateAsync({ id: doc.id, name: name.trim(), description: description.trim() || null, tags, project_id: projectId ? Number(projectId) : null })
      onClose()
    } catch (err) {
      if (err instanceof ApiError) setErrors(Object.keys(err.errors).length ? err.errors : { form: [err.message] })
    }
  }

  const errorsFor = (key: string) => Object.entries(errors).filter(([k]) => k === key || k.startsWith(key + '.')).flatMap(([, m]) => m)

  return (
    <Modal title="Edit file" onClose={onClose}>
      <form onSubmit={submit} className="flex flex-col gap-3">
        <div>
          <label htmlFor="doc-name" className="text-xs font-medium text-mu">File name</label>
          <input id="doc-name" value={name} maxLength={120} onChange={(e) => setName(e.target.value)} className={CONTROL} />
          {errorsFor('name').map((m) => <p key={m} role="alert" className="mt-1 text-xs text-danger">{m}</p>)}
        </div>
        <div>
          <label htmlFor="doc-description" className="text-xs font-medium text-mu">Description</label>
          <textarea id="doc-description" rows={3} maxLength={500} value={description} onChange={(e) => setDescription(e.target.value)} className={CONTROL} />
          {errorsFor('description').map((m) => <p key={m} role="alert" className="mt-1 text-xs text-danger">{m}</p>)}
        </div>
        <div>
          <TagInput value={tags} onChange={setTags} />
          {errorsFor('tags').map((m) => <p key={m} role="alert" className="mt-1 text-xs text-danger">{m}</p>)}
        </div>
        <div>
          <label htmlFor="doc-project" className="text-xs font-medium text-mu">Project</label>
          <select id="doc-project" value={projectId} onChange={(e) => setProjectId(e.target.value)} className={CONTROL}>
            <option value="">No project</option>
            {(projects.data?.projects ?? []).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
          </select>
          {errorsFor('project_id').map((m) => <p key={m} role="alert" className="mt-1 text-xs text-danger">{m}</p>)}
        </div>
        {errorsFor('form').map((m) => <p key={m} role="alert" className="rounded-lg bg-danger/10 px-3 py-2 text-sm text-danger">{m}</p>)}
        <div className="mt-1 flex justify-end gap-2">
          <Button onClick={onClose}>Cancel</Button>
          <Button type="submit" variant="primary" disabled={update.isPending}>Save</Button>
        </div>
      </form>
    </Modal>
  )
}
