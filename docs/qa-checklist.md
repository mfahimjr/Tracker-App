# QA checklist: viewports and themes

Inspect each page in every combination below. Switch theme with the top bar theme switcher. Check System by changing the OS color scheme.

## Combinations

| Viewport | Width x height | Light | Dark | System |
| --- | --- | --- | --- | --- |
| Mobile | 375 x 667 | [ ] | [ ] | [ ] |
| Small tablet (below 768px edge) | 767 x 1024 | [ ] | [ ] | [ ] |
| Tablet | 768 x 1024 | [ ] | [ ] | [ ] |
| Laptop | 1280 x 800 | [ ] | [ ] | [ ] |
| Desktop | 1920 x 1080 | [ ] | [ ] | [ ] |

## Pages

Login, Dashboard, Projects (list, board, timeline and detail), Leave, e-Attendance, Relations, Billing (CEO and Admin only), Directories, Profile, Assistant panel.

## Per combination

- [ ] No horizontal page scroll, no clipped or overlapping content
- [ ] Text and icons are readable (contrast) in the active theme
- [ ] No flash of the wrong theme on reload
- [ ] Theme choice persists after reload (`localStorage['tracker-theme']`)
- [ ] Below 768px: bottom navigation and drawer menu appear, sidebar is hidden, tables use cards or scroll
- [ ] At 768px and above: sidebar shows, and collapse state persists (`localStorage['tracker-sidebar']`)
- [ ] Keyboard: focus ring visible, drawer and dialogs trap focus and close on Escape
- [ ] Demo workspace indicator is visible
- [ ] Loading, empty and error states render correctly
- [ ] Status badges show an icon and label, not color alone
- [ ] Staff user does not see the Finance group; no "payroll" text anywhere
## Phase 2 extras (spec `tracker-2-phase2-extras`)
Check in light and dark, at 375 px and 1280 px.

### Projects views and detail
- [ ] List, Board and Timeline switch with the tab bar. The choice is in `?view=` and survives a reload, and a bare `/projects` opens the last choice
- [ ] Board: one column per stage plus Completed, each project once. Cards are links and Tab then Enter opens the project
- [ ] Timeline: today marker visible, projects without a deadline listed separately, deadline state shown as text and not only colour
- [ ] Filter bar changes the URL. Reload and the browser Back button restore the filters. Clear filters resets them
- [ ] Saved views: save, apply, rename and delete a view. Another user cannot see or change it
- [ ] `/projects?open=<id>` redirects to `/projects/<id>`. Calendar events, notifications, search results and the command palette open the same URL
- [ ] Detail tabs (Overview, Stages, Action items, Team, Activity, Files, Billing) follow `?tab=`. Staff do not see Billing, and `?tab=billing` shows Overview
- [ ] A project the user may not see, and an unknown id, show "Project not found"
- [ ] Team tab: owner and Managers add or remove members, other Staff do not see the controls
- [ ] Activity tab lists newest first, 25 per page, with no passwords, tokens or file paths

### Action item drawer
- [ ] Opens from the Action items tab, the Overview list, `?task=<id>` and from a comment notification. Focus moves into the drawer and Escape closes it
- [ ] Description can be edited by Managers, the project owner and the item owner only. Others read it
- [ ] Subtasks: add, tick, remove. Comments: add, edit and delete own comment, Managers delete any
- [ ] A comment containing `<b>x</b>` or `<img onerror>` shows as text
- [ ] History shows the changes to this item only

### Dashboard analytics
- [ ] Section appears below the existing charts and loads after the first paint, with a skeleton
- [ ] Range switch (30 days, 90 days, 12 months) changes all five series
- [ ] Each chart has a text summary and a data table for screen readers. On-time rate shows an empty state when nothing was completed
- [ ] An analytics failure shows its own error with Retry and leaves the other panels working
- [ ] Staff see only their own projects and only themselves in the workload series

### Contact avatars
- [ ] Contacts without a photo show initials on a colour that stays the same for the same name, with readable contrast
- [ ] Upload, replace and remove a photo on the contact slide-over. A 3 MB file, a PDF renamed to .jpg and a GIF are rejected with a message
- [ ] A broken photo URL falls back to initials
- [ ] Avatars also appear for project owners, team members and the leave roster

### Directories
- [ ] As CEO, the tree shows the seeded folders; Finance and Invoices show a lock. As Staff, only "Organisation (All Staff)" is listed and opening `?folder=<Finance id>` shows the top level
- [ ] Reloading keeps the selected folder (`?folder=`); breadcrumb, Up and the side tree agree
- [ ] New folder rejects a name that matches a sibling ignoring case; rename and move work, and moving a folder into itself is not offered
- [ ] Deleting a non-empty folder names how many folders and files go with it; the folder appears once in Trash and Restore brings back its contents
- [ ] Upload several files with the picker and by dragging files, and a folder, from the desktop onto the folder view. Each file shows progress, a bad file shows its error with Retry, and the others still upload
- [ ] An HTML file renamed to `.pdf`, an empty file and a file over 25 MB are each rejected with a message
- [ ] Uploading a file whose name exists offers "Upload as a new version"; Versions lists it, Download works for each, and Restore makes an old version current
- [ ] Preview an image, a PDF, a `.txt` with `<b>` in it (shown as text) and a CSV. A `.docx` offers Download only. Arrow keys move between files, Escape closes
- [ ] Edit adds tags (suggested as you type) and links a project; the file then shows in the project's Files tab
- [ ] Search finds files by name, description and tag across folders, shows the folder path and opens the folder or the preview
- [ ] Access: give Staff View on a folder, sign in as Staff and see it; remove it and it disappears. Staff cannot be given access to Finance
- [ ] Staff see no Rename, Move, Access, Delete, Edit, Upload or Trash controls where they lack rights
- [ ] Invoice page: attach files, view, download and detach. Detached files appear in Trash. Staff cannot reach `/api/v1/invoices/{id}/documents`

