import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Archive, ArchiveRestore, Copy, Download, LayoutGrid, List, Mail, Search } from 'lucide-react'
import { Avatar } from '../components/Avatar'
import { TabPanel, TabSwitcher } from '../components/TabSwitcher'
import { FormDialog, type FieldDef, type FormValues } from '../components/FormDialog'
import { Badge, Button, Card, EmptyState, ErrorState, Skeleton, TableScroll, td, th } from '../components/ui'
import { ApiError } from '../api/client'
import { contactsApi, type ContactDto, type ContactGroup, type ContactInput } from '../api/contacts'
import { CONTACT_GROUPS } from '../lib/constants'
import { fmtDate, isoDay } from '../lib/format'
import { useFeedback } from '../feedback/useFeedback'
import { useDebounced } from '../hooks/useDebounced'
import { useTabParam } from '../hooks/useTabParam'
import { useUserOptions } from '../hooks/useUserOptions'
import { useProjects } from '../hooks/useProjects'
import { GmailComposeDialog } from '../features/gmail/GmailComposeDialog'
import { useGmailStatus } from '../hooks/useIntegrations'
import { useArchiveContact, useContacts, useDeleteContact, useRemoveContactPhoto, useSaveContact, useUploadContactPhoto } from '../hooks/useContacts'

const TABS = CONTACT_GROUPS.map((g) => ({ key: g, label: g }))

const toInput = (c: ContactDto): ContactInput => ({
  group: c.group,
  name: c.name,
  designation: c.designation,
  department: c.department,
  phone: c.phone,
  email: c.email,
  organisation: c.organisation,
  website: c.website,
  address: c.address,
  tags: c.tags,
  notes: c.notes,
  manager_id: c.manager?.id ?? null,
  project_ids: (c.projects ?? []).map((p) => p.id),
})

export default function RelationsPage() {
  const gmail = useGmailStatus()
  const [composeTo, setComposeTo] = useState<{ id: number; email: string } | null>(null)
  const [urlParams] = useSearchParams()
  const { confirm, toast } = useFeedback()
  const [group, setGroup] = useTabParam(CONTACT_GROUPS, 'Staff')
  const [search, setSearch] = useState('')
  const [archived, setArchived] = useState(false)
  const [view, setView] = useState<'table' | 'cards'>('table')
  const [editing, setEditing] = useState<ContactDto | 'new' | null>(null)
  // ?contact=<id> opens that contact (phase 2 completion 27.5).
  const [openId, setOpenId] = useState<number | null>(() => Number(urlParams.get('contact')) || null)
  const debounced = useDebounced(search.trim())

  const params = { group, search: debounced || undefined, archived, per_page: 200 }
  const contacts = useContacts(params)
  const people = useUserOptions()
  const projects = useProjects({ per_page: 100, sort: 'name' })
  const save = useSaveContact()
  const archive = useArchiveContact()
  const remove = useDeleteContact()
  const uploadPhoto = useUploadContactPhoto()
  const removePhoto = useRemoveContactPhoto()
  const [photoError, setPhotoError] = useState<string | null>(null)

  const rows = contacts.data?.data ?? []
  const open = rows.find((c) => c.id === openId) ?? null

  useEffect(() => {
    if (openId === null) return
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && setOpenId(null)
    document.addEventListener('keydown', onKey)
    return () => document.removeEventListener('keydown', onKey)
  }, [openId])

  const fields: FieldDef[] = [
    { key: 'group', label: 'Group', type: 'select', options: CONTACT_GROUPS },
    { key: 'name', label: 'Name' },
    { key: 'designation', label: 'Designation' },
    { key: 'department', label: 'Department' },
    { key: 'phone', label: 'Contact number' },
    { key: 'organisation', label: 'Organisation' },
    { key: 'email', label: 'Email', type: 'email' },
    { key: 'website', label: 'Website' },
    { key: 'address', label: 'Business address', type: 'area' },
    { key: 'tags', label: 'Tags (comma separated)' },
    {
      key: 'manager_id',
      label: 'Relationship manager',
      type: 'select',
      choices: [{ value: '', label: 'None' }, ...(people.data ?? []).map((p) => ({ value: String(p.id), label: p.name }))],
    },
    {
      key: 'project_id',
      label: 'Linked project',
      type: 'select',
      choices: [{ value: '', label: 'None' }, ...(projects.data?.projects ?? []).map((p) => ({ value: p.id, label: p.name }))],
    },
    { key: 'notes', label: 'Notes', type: 'area' },
  ]

  async function submit(values: FormValues) {
    const text = (k: string) => String(values[k] ?? '').trim() || null
    const name = text('name')
    if (!name) return 'Enter a name.'
    const existing = editing && editing !== 'new' ? editing : null
    // The form links one project; other existing links are kept.
    const others = (existing?.projects ?? []).map((p) => p.id).filter((id) => String(id) !== String(values.project_id))
    const input: ContactInput = {
      group: String(values.group) as ContactGroup,
      name,
      designation: text('designation'),
      department: text('department'),
      phone: text('phone'),
      organisation: text('organisation'),
      email: text('email'),
      website: text('website'),
      address: text('address'),
      tags: String(values.tags ?? '').split(',').map((t) => t.trim()).filter(Boolean),
      manager_id: values.manager_id ? Number(values.manager_id) : null,
      project_ids: values.project_id ? [...others, Number(values.project_id)] : others,
      notes: text('notes'),
    }
    await save.mutateAsync({ id: existing?.id, input })
    toast(existing ? 'Contact updated.' : 'Contact added.')
    setGroup(input.group)
    setEditing(null)
  }

  async function del(c: ContactDto) {
    if (!(await confirm(`Delete ${c.name} from contacts? Archive instead to keep the history.`))) return
    remove.mutate(c.id, { onSuccess: () => setOpenId(null) })
  }

  function toggleArchive(c: ContactDto) {
    archive.mutate(
      { id: c.id, input: { ...toInput(c), archived: !c.archived } },
      { onSuccess: () => { toast(c.archived ? 'Contact restored.' : 'Contact archived.'); setOpenId(null) } },
    )
  }

  async function copy(text: string, what: string) {
    try {
      await navigator.clipboard.writeText(text)
      toast(`${what} copied.`)
    } catch {
      toast(`Could not copy the ${what.toLowerCase()}.`)
    }
  }

  const editInitial = (c: ContactDto): FormValues => ({
    group: c.group,
    name: c.name,
    designation: c.designation ?? '',
    department: c.department ?? '',
    phone: c.phone ?? '',
    organisation: c.organisation ?? '',
    email: c.email ?? '',
    website: c.website ?? '',
    address: c.address ?? '',
    tags: c.tags.join(', '),
    manager_id: c.manager ? String(c.manager.id) : '',
    project_id: c.projects?.[0] ? String(c.projects[0].id) : '',
    notes: c.notes ?? '',
  })

  return (
    <>
      <TabSwitcher
        id="relations-tabs"
        label="Contact groups"
        tabs={TABS}
        selected={group}
        onSelect={(g) => { setGroup(g); setOpenId(null) }}
        actions={<Button variant="primary" onClick={() => setEditing('new')}>Add contact</Button>}
      />

      <TabPanel tabsId="relations-tabs" tabKey={group}>
        <Card>
          <div className="mb-3 flex flex-wrap items-center gap-2">
            <label className="relative min-w-56 flex-1">
              <span className="sr-only">Search contacts</span>
              <Search className="pointer-events-none absolute top-2.5 left-2.5 size-4 text-mu" aria-hidden="true" />
              <input
                type="search"
                placeholder="Search name, organisation, email or designation"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                className="w-full rounded-lg border border-bd bg-card py-2 pr-3 pl-8"
              />
            </label>
            <label className="flex items-center gap-1.5 text-sm">
              <input type="checkbox" checked={archived} onChange={(e) => setArchived(e.target.checked)} /> Show archived
            </label>
            <div className="flex gap-1" role="group" aria-label="Layout">
              <Button aria-label="Table view" aria-pressed={view === 'table'} onClick={() => setView('table')}><List className="size-4" /></Button>
              <Button aria-label="Card view" aria-pressed={view === 'cards'} onClick={() => setView('cards')}><LayoutGrid className="size-4" /></Button>
            </div>
            <a
              href={contactsApi.exportUrl(params)}
              download
              className="inline-flex items-center gap-1.5 rounded-lg border border-bd bg-card px-3 py-2 text-sm font-medium shadow-card hover:bg-acs"
            >
              <Download className="size-4" aria-hidden="true" /> Export CSV
            </a>
          </div>

          {contacts.isError && <ErrorState title="Could not load contacts" onRetry={() => contacts.refetch()} />}
          {contacts.isPending && <Skeleton className="h-24 w-full" />}
          {contacts.data && rows.length === 0 && (
            <EmptyState
              title={debounced ? 'No matching contacts' : archived ? 'No archived contacts' : 'No contacts yet'}
              message={debounced ? 'Try another search.' : undefined}
            />
          )}

          {rows.length > 0 && view === 'table' && (
            <TableScroll>
              <table className="w-full min-w-175 border-collapse">
                <thead className="sticky top-0 bg-card">
                  <tr>
                    {['Name', 'Designation', 'Contact', 'Organisation', 'Email', ''].map((h) => (
                      <th key={h} className={th}>{h}</th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {rows.map((c) => (
                    <tr key={c.id}>
                      <td className={td}>
                        <span className="flex items-center gap-2">
                          <Avatar name={c.name} photoUrl={c.photo_url} />
                          <button type="button" className="cursor-pointer text-left font-semibold hover:underline" onClick={() => setOpenId(c.id)}>
                            {c.name}
                          </button>
                        </span>
                        {c.tags.length > 0 && <div className="mt-0.5 flex flex-wrap gap-1">{c.tags.map((t) => <Badge key={t}>{t}</Badge>)}</div>}
                      </td>
                      <td className={td}>{c.designation}</td>
                      <td className={td + ' whitespace-nowrap'}>{c.phone}</td>
                      <td className={td}>{c.organisation}</td>
                      <td className={td}>{c.email}</td>
                      <td className={td + ' whitespace-nowrap'}>
                        <Button variant="ghost" onClick={() => setEditing(c)}>Edit</Button>
                        {c.can_delete && <Button variant="danger" onClick={() => void del(c)}>Delete</Button>}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableScroll>
          )}

          {rows.length > 0 && view === 'cards' && (
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
              {rows.map((c) => (
                <button
                  key={c.id}
                  type="button"
                  onClick={() => setOpenId(c.id)}
                  className="flex cursor-pointer items-start gap-3 rounded-xl border border-bd bg-bg/60 p-3 text-left transition hover:border-ac"
                >
                  <Avatar name={c.name} photoUrl={c.photo_url} size="size-10 text-sm" />
                  <span className="min-w-0">
                    <span className="block font-semibold">{c.name}</span>
                    <span className="block truncate text-xs text-mu">{[c.designation, c.organisation].filter(Boolean).join(' · ')}</span>
                    <span className="block truncate text-xs">{c.email}</span>
                  </span>
                </button>
              ))}
            </div>
          )}
        </Card>
      </TabPanel>

      {open && (
        <div className="fixed inset-0 z-40 flex justify-end bg-nav/40" onClick={() => setOpenId(null)}>
          <aside
            role="dialog"
            aria-modal="true"
            aria-label={`Contact ${open.name}`}
            className="h-full w-full max-w-md overflow-y-auto border-l border-bd bg-card p-6 shadow-pop"
            onClick={(e) => e.stopPropagation()}
          >
            <div className="mb-4 flex items-center gap-3">
              <Avatar name={open.name} photoUrl={open.photo_url} size="size-12 text-base" />
              <div>
                <h2 className="text-lg font-semibold">{open.name}</h2>
                <p className="text-sm text-mu">{[open.designation, open.organisation].filter(Boolean).join(' · ')}</p>
              </div>
            </div>
            {/* Same rule as delete: Managers and the person who added the contact (spec 7.4). */}
            {open.can_delete && (
              <div className="mb-4 flex flex-wrap items-center gap-2">
                <label className="inline-flex cursor-pointer items-center rounded-lg border border-bd px-3 py-1.5 text-sm hover:bg-acs">
                  {open.photo_url ? 'Replace photo' : 'Upload photo'}
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="sr-only"
                    aria-label="Contact photo"
                    onChange={(e) => {
                      const file = e.target.files?.[0]
                      e.target.value = ''
                      if (!file) return
                      setPhotoError(null)
                      uploadPhoto.mutate(
                        { id: open.id, file },
                        { onError: (err) => setPhotoError(err instanceof ApiError && err.status === 422 ? (err.errors.photo?.[0] ?? err.message) : null) },
                      )
                    }}
                  />
                </label>
                {open.photo_url && <Button onClick={() => removePhoto.mutate(open.id)}>Remove photo</Button>}
                {photoError && <span role="alert" className="text-sm text-danger">{photoError}</span>}
              </div>
            )}
            <div className="mb-4 flex flex-wrap gap-2">
              {open.email && (
                <>
                  <a className="inline-flex items-center gap-1 rounded-lg border border-bd px-3 py-1.5 text-sm" href={`mailto:${open.email}`}>
                    <Mail className="size-4" aria-hidden="true" /> Email
                  </a>
                  <Button onClick={() => void copy(open.email!, 'Email')}><Copy className="mr-1 inline size-4" aria-hidden="true" />Copy email</Button>
                  {/* tracker-2-phase4-integrations 7.7 */}
                  {gmail.data?.connected && <Button onClick={() => setComposeTo({ id: open.id, email: open.email! })}>Send via Gmail</Button>}
                </>
              )}
              {open.phone && <Button onClick={() => void copy(open.phone!, 'Phone')}><Copy className="mr-1 inline size-4" aria-hidden="true" />Copy phone</Button>}
            </div>
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
              <dt className="text-mu">Group</dt><dd>{open.group}</dd>
              <dt className="text-mu">Department</dt><dd>{open.department ?? '-'}</dd>
              <dt className="text-mu">Phone</dt><dd>{open.phone ?? '-'}</dd>
              <dt className="text-mu">Email</dt><dd className="break-all">{open.email ?? '-'}</dd>
              <dt className="text-mu">Website</dt>
              <dd>{open.website ? <a href={open.website} target="_blank" rel="noopener noreferrer">{open.website}</a> : '-'}</dd>
              <dt className="text-mu">Address</dt><dd>{open.address ?? '-'}</dd>
              <dt className="text-mu">Manager</dt><dd>{open.manager?.name ?? '-'}</dd>
              <dt className="text-mu">Last contact</dt><dd>{open.last_interaction_at ? fmtDate(isoDay(open.last_interaction_at)) : '-'}</dd>
              <dt className="text-mu">Projects</dt><dd>{open.projects?.length ? open.projects.map((p) => p.name).join(', ') : '-'}</dd>
            </dl>
            {open.notes && <p className="mt-3 rounded-lg bg-bg p-3 text-sm">{open.notes}</p>}
            <div className="mt-5 flex flex-wrap gap-2">
              <Button variant="primary" onClick={() => { setEditing(open); setOpenId(null) }}>Edit</Button>
              <Button onClick={() => toggleArchive(open)}>
                {open.archived
                  ? <><ArchiveRestore className="mr-1 inline size-4" aria-hidden="true" />Restore</>
                  : <><Archive className="mr-1 inline size-4" aria-hidden="true" />Archive</>}
              </Button>
              {open.can_delete && <Button variant="danger" onClick={() => void del(open)}>Delete</Button>}
              <Button className="ml-auto" onClick={() => setOpenId(null)}>Close</Button>
            </div>
          </aside>
        </div>
      )}

      {editing && (
        <FormDialog
          title={editing === 'new' ? 'Add contact' : 'Edit contact'}
          fields={fields}
          initial={editing === 'new' ? { group, manager_id: '', project_id: '' } : editInitial(editing)}
          onSubmit={submit}
          onClose={() => setEditing(null)}
        />
      )}
      {composeTo && (
        <GmailComposeDialog initial={{ to: composeTo.email }} related={{ related_type: 'contact', related_id: composeTo.id }} simulated={Boolean(gmail.data?.simulated)} onClose={() => setComposeTo(null)} />
      )}
    </>
  )
}
