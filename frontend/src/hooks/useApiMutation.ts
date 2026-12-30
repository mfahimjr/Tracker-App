import { useMutation, useQueryClient } from '@tanstack/react-query'
import { ApiError } from '../api/client'
import { useFeedback } from '../feedback/useFeedback'
import { errorMessage } from './useProjects'

interface Options<V, R> {
  // Query key roots to refetch after success.
  invalidate: string[]
  // Success toast. A function builds it from the response and the variables.
  success?: string | ((result: R, vars: V) => string)
  // Form submits show 422 errors beside the fields, so they are not toasted.
  form?: boolean
  // Error statuses the caller shows inline itself, so they are not toasted either.
  silent?: number[]
}

// Mutation with invalidation and success or failure toasts. Button actions (approve,
// cancel, clock out) toast 422 messages too, since there is no form to show them in.
export function useApiMutation<V, R>(fn: (v: V) => Promise<R>, { invalidate, success, form = false, silent = [] }: Options<V, R>) {
  const qc = useQueryClient()
  const { toast } = useFeedback()
  return useMutation({
    mutationFn: fn,
    onSuccess: async (result, vars) => {
      await Promise.all(invalidate.map((k) => qc.invalidateQueries({ queryKey: [k] })))
      if (success) toast(typeof success === 'function' ? success(result, vars) : success)
    },
    onError: (e) => {
      if (form && e instanceof ApiError && e.status === 422) return
      if (e instanceof ApiError && silent.includes(e.status)) return
      toast(errorMessage(e))
    },
  })
}
