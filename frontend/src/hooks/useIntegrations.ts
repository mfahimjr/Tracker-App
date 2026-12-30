import { useQuery } from '@tanstack/react-query'
import { alertsApi, gmailApi, workLocationsApi, type GmailSendInput, type WorkLocationInput } from '../api/integrations'
import { useApiMutation } from './useApiMutation'

// tracker-2-phase4-integrations. Alerts refresh every 5 minutes on screen; the server fetches every 15 to 30.
export const useMyAlerts = () =>
  useQuery({ queryKey: ['alerts', 'mine'], queryFn: () => alertsApi.list({ mine: true, per_page: 10 }), refetchInterval: 300_000 })

export const useAlertsForState = (state: string | null | undefined) =>
  useQuery({ queryKey: ['alerts', 'state', state], queryFn: () => alertsApi.list({ state: state!, per_page: 10 }), enabled: Boolean(state) })

export const useAlert = (id: number | null) => useQuery({ queryKey: ['alert', id], queryFn: () => alertsApi.get(id!), enabled: id !== null })

export const useRefreshAlerts = () =>
  useApiMutation(() => alertsApi.refresh(), { invalidate: [], success: 'Refreshing alerts. This takes a moment.' })

export const useGmailStatus = () => useQuery({ queryKey: ['gmail-status'], queryFn: gmailApi.status, staleTime: 60_000 })

export const useGmailMessages = (enabled: boolean) => useQuery({ queryKey: ['gmail-messages'], queryFn: gmailApi.messages, enabled })

export const useConnectGmail = () => useApiMutation(() => gmailApi.connect(), { invalidate: ['gmail-status'] })

export const useDisconnectGmail = () =>
  useApiMutation(() => gmailApi.disconnect(), { invalidate: ['gmail-status'], success: 'Gmail disconnected' })

export const useSendGmail = () =>
  useApiMutation((input: GmailSendInput) => gmailApi.send(input), { invalidate: ['gmail-messages'], success: 'Email queued for sending', form: true })

export const useSaveWorkLocation = () =>
  useApiMutation(
    ({ id, input }: { id?: number; input: WorkLocationInput }) => (id ? workLocationsApi.update(id, input) : workLocationsApi.create(input)),
    { invalidate: ['work-locations'], success: (_r, v) => (v.id ? 'Work location saved' : 'Work location added'), form: true },
  )
