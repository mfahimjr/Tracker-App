import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { remindersApi, type ReminderInput, type ReminderParams } from '../api/reminders'
import { useApiMutation } from './useApiMutation'

export const useReminders = (params: ReminderParams) =>
  useQuery({ queryKey: ['reminders', params], queryFn: () => remindersApi.list(params), placeholderData: keepPreviousData })

export const useReminder = (id: number | null) =>
  useQuery({ queryKey: ['reminders', 'one', id], queryFn: () => remindersApi.get(id as number), enabled: id !== null, retry: false })

// Saving a reminder also refreshes the calendar, which shows reminders (phase 2 completion 11.8).
export const useSaveReminder = () =>
  useApiMutation(
    ({ id, input }: { id?: number; input: ReminderInput }) => (id ? remindersApi.update(id, input) : remindersApi.create(input)),
    { invalidate: ['reminders', 'calendar', 'search'], form: true, success: (_r, v) => (v.id ? 'Reminder updated' : 'Reminder set') },
  )

export const useDeleteReminder = () =>
  useApiMutation((id: number) => remindersApi.remove(id), { invalidate: ['reminders', 'calendar'], success: 'Reminder deleted' })
