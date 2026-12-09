import { api } from './client'

export interface UserOption {
  id: number
  name: string
}

export const usersApi = {
  options: async () => (await api.get<{ data: UserOption[] }>('/v1/users')).data,
}
