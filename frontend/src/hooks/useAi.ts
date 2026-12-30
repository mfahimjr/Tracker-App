import { useQuery } from '@tanstack/react-query'
import { aiApi, assistantApi } from '../api/ai'
import { getAppConfig } from '../api/appConfig'
import { meetingsApi } from '../api/meetings'
import { useApiMutation } from './useApiMutation'

// Whether AI is on and in which mode, from /app-config (requirements 1.4 and 9.4). Hidden while unknown.
export function useAiStatus() {
  const config = useQuery({ queryKey: ['app-config'], queryFn: getAppConfig, staleTime: 60_000 })
  return { enabled: config.data?.ai?.enabled ?? false, mode: config.data?.ai?.mode ?? 'demo', loaded: config.isSuccess }
}

export const useAiNotice = (enabled: boolean) => useQuery({ queryKey: ['ai-notice'], queryFn: aiApi.notice, enabled })

export const useAcceptAiNotice = () => useApiMutation(() => aiApi.acceptNotice(), { invalidate: ['ai-notice'] })

export const useAiSettings = (enabled: boolean) => useQuery({ queryKey: ['ai-settings'], queryFn: aiApi.settings, enabled })

export const useUpdateAiSettings = () =>
  useApiMutation(aiApi.updateSettings, { invalidate: ['ai-settings', 'app-config'], success: 'AI settings saved' })

export const useConversations = (enabled: boolean) => useQuery({ queryKey: ['assistant-conversations'], queryFn: assistantApi.list, enabled })

export const useConversation = (id: number | null) =>
  useQuery({ queryKey: ['assistant-conversation', id], queryFn: () => assistantApi.get(id!), enabled: id !== null })

export const useDeleteConversation = () =>
  useApiMutation((id: number) => assistantApi.remove(id), { invalidate: ['assistant-conversations'], success: 'Chat deleted' })

export const useMeetings = (scope: 'upcoming' | 'past', page: number) =>
  useQuery({ queryKey: ['meetings', scope, page], queryFn: () => meetingsApi.list({ scope, page }) })

// Polls every 3 seconds while a summary is being prepared, for up to 2 minutes (design, Frontend).
export const useMeeting = (id: number | null) =>
  useQuery({
    queryKey: ['meeting', id],
    queryFn: () => meetingsApi.get(id!),
    enabled: id !== null,
    refetchInterval: (q) => {
      const m = q.state.data
      const waiting = m?.summary_status === 'queued' || m?.summary_status === 'running'
      // updated_at moves when the summary is queued or starts, so polling stops 2 minutes after that.
      return waiting && Date.now() - Date.parse(m.updated_at) < 120_000 ? 3000 : false
    },
  })

const MEETING_KEYS = ['meetings', 'meeting', 'calendar']

export const useSaveMeeting = () =>
  useApiMutation(
    ({ id, input }: { id?: number; input: Parameters<typeof meetingsApi.create>[0] }) => (id ? meetingsApi.update(id, input) : meetingsApi.create(input)),
    { invalidate: MEETING_KEYS, success: (_r, v) => (v.id ? 'Meeting saved' : 'Meeting created'), form: true },
  )

export const useDeleteMeeting = () => useApiMutation((id: number) => meetingsApi.remove(id), { invalidate: MEETING_KEYS, success: 'Meeting deleted' })

export const useSummariseMeeting = () => useApiMutation((id: number) => meetingsApi.summarise(id), { invalidate: ['meeting'] })
