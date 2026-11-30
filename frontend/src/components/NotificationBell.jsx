import { useCallback, useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '../api/client'
import Icon from './Icon'
import { timeAgo } from '../utils/format'

/** Zvonce s obavijestima o promjenama na praćenim prijavama (osvježava se svake minute). */
export default function NotificationBell() {
  const [items, setItems] = useState([])
  const [unread, setUnread] = useState(0)
  const [open, setOpen] = useState(false)
  const ref = useRef(null)

  const load = useCallback(async () => {
    try {
      const json = await api('/notifikacije')
      setItems(json.data)
      setUnread(json.meta.unread)
    } catch {
      /* tiho – zvonce nije kritično */
    }
  }, [])

  useEffect(() => {
    load()
    const t = setInterval(load, 60000)
    return () => clearInterval(t)
  }, [load])

  useEffect(() => {
    const close = (e) => ref.current && !ref.current.contains(e.target) && setOpen(false)
    const onKey = (e) => {
      if (e.key === 'Escape' && ref.current?.querySelector('.bell-panel')) {
        setOpen(false)
        ref.current.querySelector('button')?.focus()
      }
    }
    document.addEventListener('click', close)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('click', close)
      document.removeEventListener('keydown', onKey)
    }
  }, [])

  const markAll = async () => {
    await api('/notifikacije/procitaj-sve', { method: 'POST' })
    setItems((list) => list.map((n) => ({ ...n, isRead: true })))
    setUnread(0)
  }

  const markOne = async (n) => {
    setOpen(false)
    if (n.isRead) return
    setItems((list) => list.map((x) => (x.id === n.id ? { ...x, isRead: true } : x)))
    setUnread((u) => Math.max(0, u - 1))
    api(`/notifikacije/${n.id}`, { method: 'PATCH' }).catch(() => {})
  }

  return (
    <div className="bell" ref={ref}>
      <button className="icon-btn" aria-label={`Obavijesti (${unread} nepročitanih)`} aria-expanded={open} onClick={() => setOpen((o) => !o)}>
        <Icon name="bell" size={22} />{unread > 0 && <span className="bell-count">{unread > 9 ? '9+' : unread}</span>}
      </button>
      {open && (
        <div className="bell-panel">
          <div className="bell-head">
            <strong>Obavijesti</strong>
            {unread > 0 && <button className="link-btn" onClick={markAll}>Označi sve pročitanim</button>}
          </div>
          {items.length === 0 ? (
            <p className="muted small bell-empty">Nema obavijesti. Pratite prijavu da biste dobivali novosti.</p>
          ) : (
            <ul>
              {items.map((n) => (
                <li key={n.id} className={n.isRead ? '' : 'unread'}>
                  <Link to={n.reportId ? `/prijave/${n.reportId}` : '/profil'} onClick={() => markOne(n)}>
                    <span>{n.message}</span>
                    <small className="muted">{timeAgo(n.createdAt)}</small>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  )
}
