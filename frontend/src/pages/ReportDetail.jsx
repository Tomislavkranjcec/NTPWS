import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { api, ApiError } from '../api/client'
import { useApi } from '../api/useApi'
import { SingleMap } from '../components/Maps'
import { CategoryChip, ConfirmDialog, ErrorState, Field, PriorityBadge, Spinner, StatusBadge } from '../components/ui'
import { useAuth } from '../context/AuthContext'
import { useToast } from '../context/ToastContext'
import { formatDateTime, PRIORITY, STATUS, timeAgo } from '../utils/format'

export default function ReportDetail() {
  const { id } = useParams()
  const { user, can } = useAuth()
  const toast = useToast()
  const navigate = useNavigate()
  const { data: r, loading, error, reload, setData } = useApi(`/prijave/${id}`)
  const comments = useApi(`/prijave/${id}/komentari`)
  const [confirmDelete, setConfirmDelete] = useState(false)
  const [busy, setBusy] = useState(false)
  const [editing, setEditing] = useState(false)

  if (loading && !r) return <Spinner />
  if (error) return <div className="container section"><ErrorState error={error} onRetry={error.status !== 404 ? reload : undefined} /><p className="center"><Link to="/prijave">← Sve prijave</Link></p></div>

  const staff = can('reports.manage')
  const requireLogin = () => {
    if (!user) {
      toast('Za ovu radnju potrebno je prijaviti se.', 'info')
      navigate('/prijava', { state: { from: `/prijave/${id}` } })
      return true
    }
    return false
  }

  const toggleVote = async () => {
    if (requireLogin()) return
    try {
      const json = await api(`/prijave/${id}/glas`, { method: r.hasVoted ? 'DELETE' : 'POST' })
      setData((d) => ({ ...d, ...json.data }))
    } catch (e) {
      toast(e.message, 'error')
    }
  }

  const toggleFollow = async () => {
    if (requireLogin()) return
    try {
      const json = await api(`/prijave/${id}/pracenje`, { method: r.isFollowing ? 'DELETE' : 'POST' })
      setData((d) => ({ ...d, ...json.data }))
      toast(json.data.isFollowing ? 'Pratite prijavu – javit ćemo vam promjene.' : 'Više ne pratite prijavu.', 'info')
    } catch (e) {
      toast(e.message, 'error')
    }
  }

  const remove = async () => {
    setBusy(true)
    try {
      await api(`/prijave/${id}`, { method: 'DELETE' })
      toast('Prijava je obrisana.')
      navigate('/prijave')
    } catch (e) {
      toast(e.message, 'error')
      setBusy(false)
      setConfirmDelete(false)
    }
  }

  const before = r.images.filter((i) => i.kind === 'prijava')
  const after = r.images.filter((i) => i.kind === 'rjesenje')
  const shareUrl = window.location.href

  return (
    <div className="container section">
      <nav className="breadcrumbs" aria-label="Putanja"><Link to="/prijave">Prijave</Link> › #{r.id}</nav>

      <div className="detail-grid">
        <div className="detail-main">
          <header className="detail-head">
            <div className="row-wrap">
              <StatusBadge status={r.status} />
              <CategoryChip category={r.category} />
              {(staff || r.priority !== 'srednja') && <PriorityBadge priority={r.priority} />}
              {r.duplicateOf && <Link className="chip chip-plain" to={`/prijave/${r.duplicateOf}`}>Duplikat prijave #{r.duplicateOf}</Link>}
            </div>
            {editing ? (
              <EditForm report={r} onDone={(updated) => { setEditing(false); if (updated) { setData((d) => ({ ...d, ...updated })); toast('Prijava je ažurirana.') } }} />
            ) : (
              <>
                <h1>{r.title}</h1>
                <p className="muted">
                  📍 {r.location.address ?? 'Adresa nije navedena'} · prijavio/la {r.author ? r.author.name : 'anonimni građanin'} · {timeAgo(r.createdAt)}
                </p>
                <p className="description">{r.description}</p>
              </>
            )}
          </header>

          {(before.length > 0 || after.length > 0) && (
            <section className="gallery-section">
              {after.length > 0 && before.length > 0 ? (
                <div className="before-after">
                  <figure><img src={before[0].url} alt="Stanje kod prijave" /><figcaption>Prije</figcaption></figure>
                  <figure><img src={after[0].url} alt="Stanje nakon rješavanja" /><figcaption className="ok">Poslije</figcaption></figure>
                </div>
              ) : null}
              <div className="gallery">
                {r.images.map((img) => (
                  <a key={img.id} href={img.url} target="_blank" rel="noreferrer" className="gallery-item">
                    <img src={img.url} alt={img.kind === 'rjesenje' ? 'Fotografija rješenja' : 'Fotografija problema'} loading="lazy" />
                    {img.kind === 'rjesenje' && <span className="gallery-tag">Rješenje</span>}
                  </a>
                ))}
              </div>
            </section>
          )}

          <section className="card pad">
            <h2>Tijek rješavanja</h2>
            <ol className="timeline">
              {r.history.map((h) => (
                <li key={h.id} style={{ '--c': STATUS[h.newStatus]?.color }}>
                  <div className="tl-dot" aria-hidden="true">{STATUS[h.newStatus]?.icon}</div>
                  <div>
                    <strong>{h.newStatusLabel}</strong> <small className="muted">· {formatDateTime(h.createdAt)}</small>
                    {h.note && <p>{h.note}</p>}
                    {h.changedBy && <small className="muted">— {h.changedBy}</small>}
                  </div>
                </li>
              ))}
            </ol>
          </section>

          <Comments reportId={id} comments={comments} staff={staff} onRequireLogin={requireLogin} />
        </div>

        <aside className="detail-side">
          <div className="card pad side-actions">
            <button className={`btn btn-lg ${r.hasVoted ? 'btn-primary' : 'btn-outline'}`} onClick={toggleVote} disabled={r.isOwner || !['nova', 'potvrdena', 'u_tijeku'].includes(r.status)} title={r.isOwner ? 'Ne možete glasati za vlastitu prijavu' : ''}>
              👍 I mene muči <strong>{r.votesCount}</strong>
            </button>
            <button className="btn btn-ghost" onClick={toggleFollow}>{r.isFollowing ? '🔕 Prestani pratiti' : '🔔 Prati prijavu'}</button>
            <small className="muted center">{r.followersCount} {r.followersCount === 1 ? 'osoba prati' : 'osoba prati'} ovu prijavu</small>
            <button className="btn btn-ghost btn-sm" onClick={() => { navigator.clipboard?.writeText(shareUrl); toast('Poveznica je kopirana.', 'info') }}>🔗 Kopiraj poveznicu</button>
            {r.canEdit && !editing && <button className="btn btn-outline btn-sm" onClick={() => setEditing(true)}>✏️ Uredi prijavu</button>}
            {r.canDelete && <button className="btn btn-danger btn-sm" onClick={() => setConfirmDelete(true)}>🗑️ Obriši prijavu</button>}
          </div>

          <SingleMap lat={r.location.lat} lng={r.location.lng} category={r.category} status={r.status} />
          <a className="small" href={`https://www.openstreetmap.org/?mlat=${r.location.lat}&mlon=${r.location.lng}#map=18/${r.location.lat}/${r.location.lng}`} target="_blank" rel="noreferrer">Otvori u OpenStreetMapu ↗</a>

          <dl className="card pad facts">
            <dt>Nadležna služba</dt><dd>{r.category.department || '—'}</dd>
            <dt>Prijavljeno</dt><dd>{formatDateTime(r.createdAt)}</dd>
            {r.resolvedAt && <><dt>Riješeno</dt><dd>{formatDateTime(r.resolvedAt)}</dd></>}
            {staff && <><dt>Dodijeljeno</dt><dd>{r.assignedTo?.name ?? 'nije dodijeljeno'}</dd></>}
          </dl>

          {staff && <StaffPanel report={r} onChange={() => { reload(); comments.reload() }} />}
        </aside>
      </div>

      <ConfirmDialog open={confirmDelete} title="Obrisati prijavu?" danger confirmLabel="Obriši" busy={busy} onConfirm={remove} onCancel={() => setConfirmDelete(false)}>
        Prijava „{r.title}”, njezine fotografije, komentari i povijest bit će trajno obrisani.
      </ConfirmDialog>
    </div>
  )
}

function EditForm({ report, onDone }) {
  const [form, setForm] = useState({ title: report.title, description: report.description })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const save = async (e) => {
    e.preventDefault()
    setBusy(true)
    try {
      const json = await api(`/prijave/${report.id}`, { method: 'PATCH', body: form })
      onDone(json.data)
    } catch (err) {
      setErrors(err.details ?? { _: err.message })
    } finally {
      setBusy(false)
    }
  }
  return (
    <form onSubmit={save} className="edit-form">
      <Field label="Naslov" name="e-title" error={errors.title}><input id="e-title" value={form.title} maxLength={150} onChange={(e) => setForm({ ...form, title: e.target.value })} /></Field>
      <Field label="Opis" name="e-desc" error={errors.description}><textarea id="e-desc" rows={5} value={form.description} maxLength={2000} onChange={(e) => setForm({ ...form, description: e.target.value })} /></Field>
      {errors._ && <div className="alert alert-error">{errors._}</div>}
      <div className="row-wrap"><button className="btn btn-primary" disabled={busy}>Spremi</button><button type="button" className="btn btn-ghost" onClick={() => onDone(null)}>Odustani</button></div>
    </form>
  )
}

function Comments({ reportId, comments, staff, onRequireLogin }) {
  const { user } = useAuth()
  const toast = useToast()
  const [body, setBody] = useState('')
  const [official, setOfficial] = useState(false)
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)

  const send = async (e) => {
    e.preventDefault()
    if (onRequireLogin()) return
    setError(null)
    if (body.trim().length < 2) return setError('Komentar mora imati najmanje 2 znaka.')
    setBusy(true)
    try {
      const json = await api(`/prijave/${reportId}/komentari`, { method: 'POST', body: { body: body.trim(), isOfficial: official } })
      comments.setData((list) => [...(list ?? []), json.data])
      setBody('')
      setOfficial(false)
    } catch (err) {
      setError(err.details?.body ?? err.message)
    } finally {
      setBusy(false)
    }
  }

  const remove = async (c) => {
    if (!window.confirm('Obrisati komentar?')) return
    try {
      await api(`/komentari/${c.id}`, { method: 'DELETE' })
      comments.setData((list) => list.filter((x) => x.id !== c.id))
    } catch (err) {
      toast(err.message, 'error')
    }
  }

  const toggleHidden = async (c) => {
    try {
      const json = await api(`/komentari/${c.id}`, { method: 'PATCH', body: { isHidden: !c.isHidden } })
      comments.setData((list) => list.map((x) => (x.id === c.id ? json.data : x)))
    } catch (err) {
      toast(err.message, 'error')
    }
  }

  return (
    <section className="card pad">
      <h2>Komentari {comments.data && <span className="muted">({comments.data.length})</span>}</h2>
      {comments.loading && <Spinner />}
      {comments.error && <ErrorState error={comments.error} onRetry={comments.reload} />}
      {comments.data?.length === 0 && <p className="muted">Još nema komentara.</p>}
      <ul className="comments">
        {comments.data?.map((c) => (
          <li key={c.id} className={`${c.isOfficial ? 'official' : ''} ${c.isHidden ? 'hidden-comment' : ''}`}>
            <div className="comment-head">
              <strong>{c.author.name}</strong>
              {c.isOfficial && <span className="badge" style={{ '--c': '#0f766e' }}>Službeni odgovor</span>}
              {c.author.isStaff && !c.isOfficial && <span className="chip chip-plain">Referent</span>}
              {c.isHidden && <span className="chip chip-plain">Skriveno</span>}
              <small className="muted">{timeAgo(c.createdAt)}</small>
              <span className="comment-actions">
                {staff && <button className="link-btn" onClick={() => toggleHidden(c)}>{c.isHidden ? 'Prikaži' : 'Sakrij'}</button>}
                {(c.isMine || staff) && <button className="link-btn danger" onClick={() => remove(c)}>Obriši</button>}
              </span>
            </div>
            <p>{c.body}</p>
          </li>
        ))}
      </ul>
      {user ? (
        <form onSubmit={send} className="comment-form">
          <label htmlFor="comment" className="sr-only">Vaš komentar</label>
          <textarea id="comment" rows={3} maxLength={1000} placeholder="Dodajte komentar ili dodatnu informaciju…" value={body} onChange={(e) => setBody(e.target.value)} aria-invalid={!!error} />
          {error && <small className="field-error" role="alert">{error}</small>}
          <div className="row-between">
            {staff ? <label className="check"><input type="checkbox" checked={official} onChange={(e) => setOfficial(e.target.checked)} /> Službeni odgovor</label> : <span />}
            <button className="btn btn-primary" disabled={busy}>{busy ? 'Šaljem…' : 'Objavi komentar'}</button>
          </div>
        </form>
      ) : (
        <p className="muted"><Link to="/prijava" state={{ from: `/prijave/${reportId}` }}>Prijavite se</Link> kako biste komentirali.</p>
      )}
    </section>
  )
}

/** Panel za komunalnog referenta: status, prioritet, dodjela, duplikat, fotografije rješenja. */
function StaffPanel({ report, onChange }) {
  const toast = useToast()
  const officers = useApi('/admin/referenti')
  const [status, setStatus] = useState('')
  const [note, setNote] = useState('')
  const [duplicateOf, setDuplicateOf] = useState('')
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)

  const patch = async (body, message) => {
    setBusy(true)
    setErrors({})
    try {
      await api(`/prijave/${report.id}`, { method: 'PATCH', body })
      toast(message)
      setStatus('')
      setNote('')
      setDuplicateOf('')
      onChange()
    } catch (err) {
      setErrors(err instanceof ApiError ? { ...err.details, _: Object.keys(err.details).length ? null : err.message } : { _: err.message })
    } finally {
      setBusy(false)
    }
  }

  const upload = async (e) => {
    const files = Array.from(e.target.files)
    e.target.value = ''
    if (!files.length) return
    const fd = new FormData()
    files.forEach((f) => fd.append('images[]', f))
    fd.append('kind', 'rjesenje')
    try {
      await api(`/prijave/${report.id}/slike`, { method: 'POST', form: fd })
      toast('Fotografija rješenja je dodana.')
      onChange()
    } catch (err) {
      toast(err.details ? Object.values(err.details).join(' ') : err.message, 'error')
    }
  }

  return (
    <div className="card pad staff-panel">
      <h3>🛠️ Obrada prijave</h3>
      <Field label="Promijeni status" name="st" error={errors.status}>
        <select id="st" value={status} onChange={(e) => setStatus(e.target.value)}>
          <option value="">— odaberite —</option>
          {report.allowedTransitions.map((s) => <option key={s} value={s}>{STATUS[s].icon} {STATUS[s].label}</option>)}
        </select>
      </Field>
      <Field label="Napomena za građane" name="note" error={errors.note} hint={status === 'odbijena' ? 'Obavezno navedite razlog odbijanja.' : 'Vidljivo u tijeku rješavanja.'}>
        <textarea id="note" rows={2} maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} />
      </Field>
      <button className="btn btn-primary" disabled={!status || busy} onClick={() => patch({ status, note }, 'Status je promijenjen, pratitelji su obaviješteni.')}>Spremi status</button>

      <hr />
      <Field label="Prioritet" name="prio">
        <select id="prio" value={report.priority} onChange={(e) => patch({ priority: e.target.value }, 'Prioritet je promijenjen.')} disabled={busy}>
          {Object.entries(PRIORITY).map(([k, p]) => <option key={k} value={k}>{p.label}</option>)}
        </select>
      </Field>
      <Field label="Dodijeli referentu" name="assign" error={errors.assignedTo}>
        <select id="assign" value={report.assignedTo?.id ?? ''} onChange={(e) => patch({ assignedTo: e.target.value ? Number(e.target.value) : null }, 'Dodjela je spremljena.')} disabled={busy}>
          <option value="">— nije dodijeljeno —</option>
          {officers.data?.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
        </select>
      </Field>

      {['nova', 'potvrdena', 'u_tijeku'].includes(report.status) && (
        <Field label="Označi kao duplikat prijave #" name="dup" error={errors.duplicateOf}>
          <div className="row-wrap">
            <input id="dup" type="number" min="1" value={duplicateOf} onChange={(e) => setDuplicateOf(e.target.value)} style={{ maxWidth: 110 }} />
            <button className="btn btn-outline btn-sm" disabled={!duplicateOf || busy} onClick={() => patch({ duplicateOf: Number(duplicateOf), note }, 'Prijava je označena kao duplikat.')}>Označi</button>
          </div>
        </Field>
      )}

      <label className="btn btn-outline btn-sm file-btn">
        📷 Dodaj fotografiju rješenja
        <input type="file" accept="image/jpeg,image/png,image/webp" multiple hidden onChange={upload} />
      </label>
      {errors._ && <div className="alert alert-error">{errors._}</div>}
    </div>
  )
}
