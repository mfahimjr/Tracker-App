import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { notificationsApi, type NotificationParams } from '../api/notifications'
import type { NotificationCategory } from '../lib/constants'
import { useApiMutation } from './useApiMutation'

// Phase 2 completion 16.2: refresh every 60 seconds while the tab is visible, and on focus.
export const useUnreadCount = () =>
  useQuery({
    queryKey: ['notifications', 'unread-count'],
    queryFn: notificationsApi.unreadCount,
    refetchInterval: 60_000,
    refetchIntervalInBackground: false,
    refetchOnWindowFocus: true,
  })

export const useNotifications = (params: NotificationParams, enabled = true) =>
  useQuery({
    queryKey: ['notifications', 'list', params],
    queryFn: () => notificationsApi.list(params),
    placeholderData: keepPreviousData,
    enabled,
  })

export const useMarkRead = () => useApiMutation((id: string) => notificationsApi.markRead(id), { invalidate: ['notifications'] })

export const useMarkAllRead = () =>
  useApiMutation((category?: NotificationCategory) => notificationsApi.markAllRead(category), {
    invalidate: ['notifications'],
    success: (marked) => (marked === 1 ? '1 notification marked as read' : `${marked} notifications marked as read`),
  })
