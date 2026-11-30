import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { api, setCsrfToken } from '../api/client'

const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [permissions, setPermissions] = useState([])
  const [ready, setReady] = useState(false)
  const [serverDown, setServerDown] = useState(false)

  const apply = useCallback((data) => {
    setUser(data?.user ?? null)
    setPermissions(data?.permissions ?? [])
    if (data?.csrfToken) setCsrfToken(data.csrfToken)
  }, [])

  const refresh = useCallback(async () => {
    try {
      const json = await api('/auth/me')
      apply(json.data)
      setServerDown(false)
    } catch {
      setServerDown(true)
    } finally {
      setReady(true)
    }
  }, [apply])

  useEffect(() => {
    refresh()
  }, [refresh])

  const login = useCallback(async (email, password) => {
    const json = await api('/auth/prijava', { method: 'POST', body: { email, password } })
    apply(json.data)
    return json.data.user
  }, [apply])

  const register = useCallback(async (payload) => {
    const json = await api('/auth/registracija', { method: 'POST', body: payload })
    apply(json.data)
    return json.data.user
  }, [apply])

  const logout = useCallback(async () => {
    try {
      await api('/auth/odjava', { method: 'POST' })
    } finally {
      apply(null)
      setCsrfToken(null)
    }
  }, [apply])

  const can = useCallback((permission) => permissions.includes(permission), [permissions])

  const value = useMemo(
    () => ({ user, permissions, ready, serverDown, can, login, register, logout, refresh, setUser }),
    [user, permissions, ready, serverDown, can, login, register, logout, refresh]
  )
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

export function useAuth() {
  return useContext(AuthContext)
}
