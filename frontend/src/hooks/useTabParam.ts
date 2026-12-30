import { useCallback } from 'react'
import { useSearchParams } from 'react-router-dom'

// Selected tab lives in the `tab` query param. Unknown or missing values fall
// back to defaultKey without rewriting the URL.
export function useTabParam<K extends string>(
  keys: readonly K[],
  defaultKey: K,
): [K, (key: K) => void] {
  const [searchParams, setSearchParams] = useSearchParams()
  const raw = searchParams.get('tab')
  const tab = keys.find((k) => k === raw) ?? defaultKey

  const setTab = useCallback(
    (key: K) => {
      setSearchParams(
        (prev) => {
          const next = new URLSearchParams(prev)
          next.set('tab', key)
          return next
        },
        { replace: true },
      )
    },
    [setSearchParams],
  )

  return [tab, setTab]
}
