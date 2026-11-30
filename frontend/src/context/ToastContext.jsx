import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react'
import Icon from '../components/Icon'

const ToastContext = createContext(() => {})

/** Kratke poruke o uspjehu ili pogrešci izvršene radnje. */
export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([])
  const [paused, setPaused] = useState(false)
  const timers = useRef(new Map()) // id -> { remaining, started, handle }

  // izlaz: označi pa ukloni nakon kratkog fade-a (izlaz brži od ulaza)
  const dismiss = useCallback((id) => {
    const t = timers.current.get(id)
    if (t) clearTimeout(t.handle)
    timers.current.delete(id)
    setToasts((all) => all.map((x) => (x.id === id ? { ...x, leaving: true } : x)))
    setTimeout(() => setToasts((all) => all.filter((x) => x.id !== id)), 180)
  }, [])

  const schedule = useCallback((id, ms) => {
    timers.current.set(id, { remaining: ms, started: Date.now(), handle: setTimeout(() => dismiss(id), ms) })
  }, [dismiss])

  const toast = useCallback((message, type = 'success') => {
    const id = Math.random().toString(36).slice(2)
    setToasts((t) => [...t, { id, message, type }])
    schedule(id, 4500)
  }, [schedule])

  // vrijeme stoji dok je pokazivač na obavijesti ili je kartica preglednika skrivena
  useEffect(() => {
    const onVis = () => setPaused(document.hidden)
    document.addEventListener('visibilitychange', onVis)
    return () => document.removeEventListener('visibilitychange', onVis)
  }, [])
  useEffect(() => {
    for (const [id, t] of timers.current) {
      if (paused) {
        clearTimeout(t.handle)
        t.remaining -= Date.now() - t.started
      } else {
        t.started = Date.now()
        t.handle = setTimeout(() => dismiss(id), Math.max(t.remaining, 1200))
      }
    }
  }, [paused, dismiss])

  return (
    <ToastContext.Provider value={toast}>
      {children}
      <div className="toasts" role="status" aria-live="polite" onMouseEnter={() => setPaused(true)} onMouseLeave={() => setPaused(document.hidden)}>
        {toasts.map((t) => (
          <div key={t.id} className={`toast toast-${t.type}`} data-leaving={t.leaving || undefined}>
            <Icon name={t.type === 'error' ? 'alert' : t.type === 'info' ? 'info' : 'check'} />
            <span>{t.message}</span>
            <button className="toast-close" aria-label="Zatvori" onClick={() => dismiss(t.id)}><Icon name="close" size={18} /></button>
          </div>
        ))}
      </div>
    </ToastContext.Provider>
  )
}

export function useToast() {
  return useContext(ToastContext)
}
