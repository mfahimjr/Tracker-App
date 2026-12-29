import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { contactsApi, type ContactInput, type ContactParams } from '../api/contacts'
import { useApiMutation } from './useApiMutation'

export const useContacts = (params: ContactParams) =>
  useQuery({ queryKey: ['contacts', params], queryFn: () => contactsApi.list(params), placeholderData: keepPreviousData })

export const useSaveContact = () =>
  useApiMutation(
    ({ id, input }: { id?: number; input: ContactInput }) => (id ? contactsApi.update(id, input) : contactsApi.create(input)),
    { invalidate: ['contacts'], form: true },
  )

export const useArchiveContact = () =>
  useApiMutation(
    ({ id, input }: { id: number; input: ContactInput }) => contactsApi.update(id, input),
    { invalidate: ['contacts'] },
  )

export const useDeleteContact = () =>
  useApiMutation((id: number) => contactsApi.remove(id), { invalidate: ['contacts'], success: 'Contact deleted' })
export const useUploadContactPhoto = () =>
  useApiMutation(({ id, file }: { id: number; file: File }) => contactsApi.uploadPhoto(id, file), {
    invalidate: ['contacts'],
    success: 'Photo saved',
    form: true,
  })

export const useRemoveContactPhoto = () =>
  useApiMutation((id: number) => contactsApi.removePhoto(id), { invalidate: ['contacts'], success: 'Photo removed' })
