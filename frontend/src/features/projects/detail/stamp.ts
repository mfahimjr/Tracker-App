import { fmtDate, fmtIsoTime, isoDay } from '../../../lib/format'

// A UTC instant ending in Z, shown in Malaysia time (spec 3.7).
export const fmtStamp = (iso: string) => `${fmtDate(isoDay(iso))} ${fmtIsoTime(iso)}`