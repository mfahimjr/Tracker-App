// Shared constants. Keep stage and status names in sync with the backend enums.

export const LEAVE_TYPES = ['Annual', 'Medical', 'Unpaid', 'Replacement'] as const
export const LEAVE_PERIODS = ['Full', 'AM', 'PM'] as const
// Mirror App\Enums\LeaveStatus and App\Enums\LeaveAction (Requirement 1.3).
export const LEAVE_STATUSES = ['Pending', 'Approved', 'Rejected', 'Cancelled'] as const
export const LEAVE_ACTIONS = [
  'Submitted',
  'Updated',
  'Approved',
  'Rejected',
  'Cancelled',
  'Clarification requested',
] as const

export const PLACES = [
  { key: 'WFO', label: 'Office' },
  { key: 'WFH', label: 'Home' },
  { key: 'OnSite', label: 'On site' },
] as const

export type PlaceKey = (typeof PLACES)[number]['key']

export const PLACE_LABEL: Record<PlaceKey, string> = { WFO: 'Office', WFH: 'Home', OnSite: 'On site' }

// Accepted Google Maps link hosts (spec 5.9).
export const GOOGLE_MAPS_RE = /^https:\/\/(www\.)?(google\.[a-z.]+\/maps|maps\.google\.[a-z.]+|maps\.app\.goo\.gl|goo\.gl\/maps)/i

export const CONTACT_GROUPS = ['Staff', 'Partner', 'Client'] as const
// Mirror App\Enums\InvoiceStatus, TransactionType, TransactionStatus and PaymentMethod, and
// the categories in backend/config/finance.php. Overdue is derived, not stored.
export const INVOICE_STATUSES = ['Draft', 'Sent', 'Partially paid', 'Paid', 'Cancelled'] as const
export type InvoiceStatus = (typeof INVOICE_STATUSES)[number]
export const SUBSCRIPTION_CYCLES = ['Monthly', 'Quarterly', 'Yearly'] as const
export const SUBSCRIPTION_STATUSES = ['Active', 'Paused', 'Cancelled'] as const
export const TRANSACTION_TYPES = ['Income', 'Expense'] as const
export type TransactionType = (typeof TRANSACTION_TYPES)[number]
export const TRANSACTION_STATUSES = ['Completed', 'Pending', 'Failed'] as const
export type TransactionStatus = (typeof TRANSACTION_STATUSES)[number]
export const PAYMENT_METHODS = ['Bank transfer', 'FPX', 'Card', 'Cash', 'Cheque', 'Billplz', 'Other'] as const
export type PaymentMethod = (typeof PAYMENT_METHODS)[number]
export const TRANSACTION_CATEGORIES: Record<TransactionType, readonly string[]> = {
  Income: ['Client payment', 'Grant', 'Refund received', 'Other income'],
  Expense: ['Software', 'Hosting', 'Equipment', 'Travel', 'Training', 'Office', 'Marketing', 'Professional fees', 'Contractors', 'Other expense'],
}
export const DEFAULT_TAX_RATE = 8

// Mirror App\Enums\Theme, LeadTime, NotificationCategory and InvitationStatus (phase 2 completion 4.7, 28.6).
export const THEMES = ['light', 'dark', 'system'] as const
export type ThemeValue = (typeof THEMES)[number]

export const LEAD_TIMES = [
  { value: 0, label: 'At due time' },
  { value: 60, label: '1 hour before' },
  { value: 1440, label: '1 day before' },
] as const
export type LeadTimeValue = (typeof LEAD_TIMES)[number]['value']

export const NOTIFICATION_CATEGORIES = [
  { value: 'leave', label: 'Leave', managersOnly: false },
  { value: 'reminders', label: 'Reminders', managersOnly: false },
  { value: 'action_items', label: 'Action items', managersOnly: false },
  { value: 'project_deadlines', label: 'Project deadlines', managersOnly: false },
  { value: 'announcements', label: 'Announcements', managersOnly: false },
  { value: 'attendance', label: 'Attendance', managersOnly: true },
  { value: 'billing', label: 'Billing', managersOnly: true },
  { value: 'alerts', label: 'Weather and flood alerts', managersOnly: false },
] as const
export type NotificationCategory = (typeof NOTIFICATION_CATEGORIES)[number]['value']

export const INVITATION_STATUSES = ['Pending', 'Expired', 'Accepted', 'Revoked'] as const
export type InvitationStatus = (typeof INVITATION_STATUSES)[number]

// Mirror App\Enums\Currency and App\Support\Costing::SECTIONS.
export const CURRENCIES = ['MYR', 'USD', 'SGD', 'EUR', 'GBP', 'AUD'] as const
export type Currency = (typeof CURRENCIES)[number]
export const COSTING_SECTIONS = [
  { value: 'labour', label: 'Hours and resources' },
  { value: 'services', label: 'External services' },
  { value: 'software', label: 'Software' },
  { value: 'equipment', label: 'Equipment' },
  { value: 'travel', label: 'Travel' },
  { value: 'training', label: 'Training' },
  { value: 'misc', label: 'Miscellaneous' },
] as const
export type CostingSection = (typeof COSTING_SECTIONS)[number]['value']

// Mirror App\Support\MalaysianStates::ALL (tracker-2-phase4-integrations 4.1).
export const MALAYSIAN_STATES = [
  'Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Perak', 'Perlis', 'Pulau Pinang',
  'Sabah', 'Sarawak', 'Selangor', 'Terengganu', 'W.P. Kuala Lumpur', 'W.P. Labuan', 'W.P. Putrajaya',
] as const
