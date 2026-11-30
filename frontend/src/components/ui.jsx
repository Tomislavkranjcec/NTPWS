import { useEffect, useRef } from 'react'
import { PRIORITY, STATUS, NEWS_STATUS } from '../utils/format'
import Icon, { categoryIconName } from './Icon'

export function Spinner({ label = 'Učitavanje…' }) {
  return (
    <div className="spinner-wrap" role="status">
      <span className="spinner" aria-hidden="true" />
      <span className="muted">{label}</span>
    </div>
  )
}

export function EmptyState({ icon = 'search', title, children, action }) {
  return (
    <div className="empty">
      <div className="empty-icon"><Icon name={icon} size={30} /></div>
      <h3>{title}</h3>
      {children && <p className="muted">{children}</p>}
      {action}
    </div>
  )
}

/** Prikaz pogreške – uključujući nedostupnost poslužitelja ili servisa. */
export function ErrorState({ error, onRetry }) {
  const offline = error?.code === 'NETWORK' || error?.code === 'SERVER' || error?.status >= 500
  return (
    <div className="empty error-state" role="alert">
      <div className="empty-icon"><Icon name={offline ? 'offline' : error?.status === 404 ? 'compass' : 'alert'} size={30} /></div>
      <h3>{offline ? 'Servis trenutno nije dostupan' : error?.status === 404 ? 'Nije pronađeno' : 'Došlo je do pogreške'}</h3>
      <p className="muted">{error?.message}</p>
      {onRetry && <button className="btn btn-outline" onClick={onRetry}>Pokušaj ponovno</button>}
    </div>
  )
}

export function StatusBadge({ status }) {
  const s = STATUS[status] ?? { label: status, color: 'var(--muted)' }
  return <span className="badge" style={{ '--c': s.color }}>{s.label}</span>
}

export function PriorityBadge({ priority }) {
  const p = PRIORITY[priority] ?? { label: priority, color: 'var(--muted)' }
  return <span className="badge badge-soft" style={{ '--c': p.color }}>{p.label}<span className="sr-only"> prioritet</span></span>
}

export function NewsStatusBadge({ status }) {
  const s = NEWS_STATUS[status] ?? { label: status, color: 'var(--muted)' }
  return <span className="badge" style={{ '--c': s.color }}>{s.label}</span>
}

export function CategoryChip({ category }) {
  if (!category) return null
  return (
    <span className="chip" style={{ '--c': category.color ?? 'var(--muted)' }}>
      <Icon name={categoryIconName(category.slug)} size={18} /> {category.name}
    </span>
  )
}

export function Pagination({ meta, onPage }) {
  if (!meta || meta.totalPages <= 1) return null
  const { page, totalPages } = meta
  const pages = []
  for (let p = Math.max(1, page - 2); p <= Math.min(totalPages, page + 2); p++) pages.push(p)
  return (
    <nav className="pagination" aria-label="Straničenje">
      <button className="btn btn-ghost" disabled={page <= 1} onClick={() => onPage(page - 1)}><Icon name="chevronLeft" size={18} /> Prethodna</button>
      {pages[0] > 1 && <><button className="page" onClick={() => onPage(1)}>1</button>{pages[0] > 2 && <span>…</span>}</>}
      {pages.map((p) => (
        <button key={p} className={`page ${p === page ? 'active' : ''}`} aria-current={p === page ? 'page' : undefined} onClick={() => onPage(p)}>{p}</button>
      ))}
      {pages.at(-1) < totalPages && <>{pages.at(-1) < totalPages - 1 && <span>…</span>}<button className="page" onClick={() => onPage(totalPages)}>{totalPages}</button></>}
      <button className="btn btn-ghost" disabled={page >= totalPages} onClick={() => onPage(page + 1)}>Sljedeća <Icon name="chevronRight" size={18} /></button>
      <span className="muted small">ukupno {meta.total}</span>
    </nav>
  )
}

/** Polje obrasca s oznakom, pomoći i porukom pogreške. */
export function Field({ label, name, error, hint, children, required }) {
  return (
    <div className={`field ${error ? 'has-error' : ''}`}>
      <label htmlFor={name}>
        {label} {required && <span className="req" aria-hidden="true">*</span>}
      </label>
      {children}
      {hint && !error && <small className="hint" id={`${name}-hint`}>{hint}</small>}
      {error && <small className="field-error" id={`${name}-error`} role="alert">{error}</small>}
    </div>
  )
}

export function FormError({ error }) {
  if (!error) return null
  return <div className="alert alert-error" role="alert">{error.message}</div>
}

/** Modalni dijalog za potvrdu brisanja i sličnih radnji. */
export function ConfirmDialog({ open, title, children, confirmLabel = 'Potvrdi', danger, onConfirm, onCancel, busy }) {
  const ref = useRef(null)
  useEffect(() => {
    const d = ref.current
    if (!d) return
    if (open && !d.open) d.showModal()
    if (!open && d.open) d.close()
  }, [open])
  return (
    <dialog ref={ref} className="dialog" onCancel={(e) => { e.preventDefault(); onCancel() }}>
      <h3>{title}</h3>
      <div className="dialog-body">{children}</div>
      <div className="dialog-actions">
        <button className="btn btn-ghost" onClick={onCancel} disabled={busy}>Odustani</button>
        <button className={`btn ${danger ? 'btn-danger' : 'btn-primary'}`} onClick={onConfirm} disabled={busy}>
          {busy ? 'Pričekajte…' : confirmLabel}
        </button>
      </div>
    </dialog>
  )
}
