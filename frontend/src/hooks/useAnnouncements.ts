import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { announcementsApi, type AnnouncementInput, type AnnouncementParams } from '../api/announcements'
import { useApiMutation } from './useApiMutation'

const INVALIDATE = ['announcements']

export const useAnnouncements = (params: AnnouncementParams) =>
  useQuery({
    queryKey: ['announcements', params],
    queryFn: () => announcementsApi.list(params),
    placeholderData: keepPreviousData,
  })

export const usePostAnnouncement = () =>
  useApiMutation((input: AnnouncementInput) => announcementsApi.create(input), { invalidate: INVALIDATE, form: true })

export const useModerateAnnouncement = () =>
  useApiMutation(
    ({ id, action }: { id: number; action: 'approve' | 'reject' }) => announcementsApi[action](id),
    { invalidate: INVALIDATE },
  )

export const usePinAnnouncement = () =>
  useApiMutation(
    ({ id, pinned }: { id: number; pinned: boolean }) => announcementsApi.update(id, { pinned }),
    { invalidate: INVALIDATE },
  )

export const useDeleteAnnouncement = () =>
  useApiMutation((id: number) => announcementsApi.remove(id), { invalidate: INVALIDATE, success: 'Announcement deleted' })
