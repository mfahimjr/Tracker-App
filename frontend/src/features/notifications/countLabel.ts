// The bell badge: the unread count, shown as 9+ above nine (phase 2 completion 16.1).
export const countLabel = (count: number) => (count > 9 ? '9+' : String(count))
