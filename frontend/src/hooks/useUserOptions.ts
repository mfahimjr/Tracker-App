import { useQuery } from '@tanstack/react-query'
import { usersApi } from '../api/users'

export const useUserOptions = () =>
  useQuery({ queryKey: ['user-options'], queryFn: usersApi.options, staleTime: 5 * 60_000 })
