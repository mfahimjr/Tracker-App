// "1,234.56" or "1234.5" in ringgit to whole sen, without floating-point drift.
export function ringgitToSen(value: string | number): number {
  const text = String(value ?? '').replace(/,/g, '').trim()
  const match = /^(\d*)(?:\.(\d{0,2})\d*)?$/.exec(text)
  if (!match) return 0
  const whole = Number(match[1] || '0')
  const cents = Number((match[2] ?? '').padEnd(2, '0') || '0')
  return whole * 100 + cents
}

export const senToRinggit = (sen: number) => (sen / 100).toFixed(2)
