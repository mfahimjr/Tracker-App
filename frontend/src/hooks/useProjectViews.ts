import { useQuery } from '@tanstack/react-query'
import { projectViewsApi, type SavedViewFilters } from '../api/projectViews'
import { useApiMutation } from './useApiMutation'

export const useSavedViews = () => useQuery({ queryKey: ['project-views'], queryFn: projectViewsApi.list })

export const useSaveView = () =>
  useApiMutation(({ name, filters }: { name: string; filters: SavedViewFilters }) => projectViewsApi.create(name, filters), {
    invalidate: ['project-views'],
    success: 'View saved',
    form: true,
  })

export const useRenameView = () =>
  useApiMutation(({ id, name }: { id: number; name: string }) => projectViewsApi.rename(id, name), {
    invalidate: ['project-views'],
    success: 'View renamed',
    form: true,
  })

export const useDeleteView = () =>
  useApiMutation((id: number) => projectViewsApi.remove(id), { invalidate: ['project-views'], success: 'View deleted' })