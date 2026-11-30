import { useCallback, useEffect, useState } from 'react'
import { api } from './client'

/**
 * Dohvat podataka s API-ja uz stanja učitavanja i pogreške.
 * const { data, meta, loading, error, reload } = useApi('/vijesti?page=1')
 */
export function useApi(path, { enabled = true } = {}) {
  const [state, setState] = useState({ data: null, meta: null, loading: enabled, error: null })
  const [tick, setTick] = useState(0)

  useEffect(() => {
    if (!enabled || !path) {
      setState((s) => ({ ...s, loading: false }))
      return
    }
    const controller = new AbortController()
    setState((s) => ({ ...s, loading: true, error: null }))
    api(path, { signal: controller.signal })
      .then((json) => setState({ data: json?.data ?? null, meta: json?.meta ?? null, loading: false, error: null }))
      .catch((error) => {
        if (error.name !== 'AbortError') setState({ data: null, meta: null, loading: false, error })
      })
    return () => controller.abort()
  }, [path, enabled, tick])

  const reload = useCallback(() => setTick((t) => t + 1), [])
  const setData = useCallback((updater) => setState((s) => ({ ...s, data: typeof updater === 'function' ? updater(s.data) : updater })), [])
  return { ...state, reload, setData }
}
