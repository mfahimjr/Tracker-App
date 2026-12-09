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

Login, Dashboard, Projects (list and detail), Leave, e-Attendance, Relations, Billing (CEO and Admin only), Directories, Profile, Assistant panel.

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
