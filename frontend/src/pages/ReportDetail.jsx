import { useLayoutEffect, useRef, useState } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom'
import { api, ApiError } from '../api/client'
import { useApi } from '../api/useApi'
import Icon from '../components/Icon'
import { SingleMap } from '../components/Maps'
import Receipt from '../components/Receipt'
import { Stamp } from '../components/Stamps'
import { ConfirmDialog, ErrorState, Field, Spinner, StatusBadge } from '../components/ui'
import { useAuth } from '../context/AuthContext'
import { useToast } from '../context/ToastContext'
import { formatDateTime, PRIORITY, reportNo, STATUS, stampDate, timeAgo } from '../utils/format'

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
  // žig se utiskuje samo kad se nešto upravo dogodilo: nova prijava ili promjena statusa
  const justFiled = !!useLocation().state?.justFiled
  const [statusChanged, setStatusChanged] = useState(false)

  if (loading && !r) {
    return (
      <div className="container section">
        <nav className="breadcrumbs" aria-label="Putanja"><Link to="/prijave">Prijave</Link> <Icon name="chevronRight" size={16} /> <span aria-current="page">{reportNo(id)}</span></nav>
        <div className="detail-grid">
          <div className="detail-main">
            <article className="receipt detail-receipt receipt-loading" aria-busy="true">
              <div className="receipt-stub">
                <div>
                  <div className="label">Prijava br.</div>
                  <div className="receipt-no">{reportNo(id)}</div>
                </div>
              </div>
              <div className="receipt-body" role="status">
                <span className="sr-only">Učitavanje prijave…</span>
                <span className="ph-line ph-title" aria-hidden="true" />
                <span className="ph-line ph-short" aria-hidden="true" />
                <span className="ph-line" aria-hidden="true" />
                <span className="ph-line ph-mid" aria-hidden="true" />
              </div>
            </article>
          </div>
        </div>
      </div>
    )
  }
  if (error) return <div className="container section"><ErrorState error={error} onRetry={error.status !== 404 ? reload : undefined} /><p className="center"><Link to="/prijave" className="go"><Icon name="arrowLeft" size={18} /> Sve prijave</Link></p></div>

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
      <nav className="breadcrumbs" aria-label="Putanja"><Link to="/prijave">Prijave</Link> <Icon name="chevronRight" size={16} /> <span aria-current="page">{reportNo(r.id)}</span></nav>

      <div className="detail-grid">
        <div className="detail-main">
          <Receipt report={r} headingLevel={1} className="detail-receipt" showPriority={staff || r.priority !== 'srednja'} animateLatest={justFiled || statusChanged}>
            <p className="byline">
              <span><StatusBadge status={r.status} /></span>
              <span>prijavio/la {r.author ? r.author.name : 'anonimni građanin'}{r.isGuest ? ' (bez računa)' : ''} · {timeAgo(r.createdAt)}</span>
              {r.duplicateOf && <Link to={`/prijave/${r.duplicateOf}`}>Duplikat prijave {reportNo(r.duplicateOf)}</Link>}
            </p>
            {editing ? (
              <EditForm report={r} onDone={(updated) => { setEditing(false); if (updated) { setData((d) => ({ ...d, ...updated })); toast('Prijava je ažurirana.') } }} />
            ) : (
              <p className="description">{r.description}</p>
            )}
          </Receipt>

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
              {r.history.map((h, i) => (
                <li key={h.id}>
                  <Stamp status={h.newStatus} date={stampDate(h.createdAt)} size="sm" tilt={[-6, 4, -3, 5, -4][i % 5]} />
                  <div>
                    <strong>{h.newStatusLabel}</strong> <span className="when">· {formatDateTime(h.createdAt)}</span>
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
          {staff && <StaffPanel report={r} onChange={(changedStatus) => { if (changedStatus) setStatusChanged(true); reload(); comments.reload() }} />}
          <div className="card pad side-actions">
            <button className={`btn btn-lg ${r.hasVoted ? 'btn-primary' : 'btn-outline'}`} onClick={toggleVote} aria-pressed={!!r.hasVoted} disabled={r.isOwner || !['nova', 'potvrdena', 'u_tijeku'].includes(r.status)} title={r.isOwner ? 'Ne možete glasati za vlastitu prijavu' : ''}>
              <span className="row-wrap"><Icon name="metoo" /> I mene muči</span> <Count value={r.votesCount} />
            </button>
            <button className="btn btn-ghost" onClick={toggleFollow} aria-pressed={!!r.isFollowing}><Icon name={r.isFollowing ? 'bellOff' : 'bell'} /> {r.isFollowing ? 'Prestani pratiti' : 'Prati prijavu'}</button>
            <small className="muted">{r.followersCount} {r.followersCount === 1 ? 'osoba prati' : 'osoba prati'} ovu prijavu</small>
            <hr className="divider" />
            <button className="btn btn-ghost btn-sm" onClick={() => { navigator.clipboard?.writeText(shareUrl); toast('Poveznica je kopirana.', 'info') }}><Icon name="link" size={18} /> Kopiraj poveznicu</button>
            {r.canEdit && !editing && <button className="btn btn-ghost btn-sm" onClick={() => setEditing(true)}><Icon name="edit" size={18} /> Uredi prijavu</button>}
            {r.canDelete && <button className="btn btn-danger btn-sm" onClick={() => setConfirmDelete(true)}><Icon name="trash" size={18} /> Obriši prijavu</button>}
          </div>

          <SingleMap lat={r.location.lat} lng={r.location.lng} category={r.category} status={r.status} />
          <a className="small" href={`https://www.openstreetmap.org/?mlat=${r.location.lat}&mlon=${r.location.lng}#map=18/${r.location.lat}/${r.location.lng}`} target="_blank" rel="noreferrer" className="go">Otvori u OpenStreetMapu <Icon name="external" size={16} /></a>

          <dl className="card pad facts">
            <dt>Nadležna služba</dt><dd>{r.category.department || '—'}</dd>
            <dt>Prijavljeno</dt><dd>{formatDateTime(r.createdAt)}</dd>
            {r.resolvedAt && <><dt>Riješeno</dt><dd>{formatDateTime(r.resolvedAt)}</dd></>}
            {staff && <><dt>Dodijeljeno</dt><dd>{r.assignedTo?.name ?? 'nije dodijeljeno'}</dd></>}
            {staff && r.reporterEmail && <><dt>Kontakt</dt><dd><a href={`mailto:${r.reporterEmail}`}>{r.reporterEmail}</a></dd></>}
          </dl>

        </aside>
      </div>

      <ConfirmDialog open={confirmDelete} title="Obrisati prijavu?" danger confirmLabel="Obriši" busy={busy} onConfirm={remove} onCancel={() => setConfirmDelete(false)}>
        Prijava „{r.title}”, njezine fotografije, komentari i povijest bit će trajno obrisani.
      </ConfirmDialog>
    </div>
  )
}

/** Brojka koja se pri promjeni „okrene” za jedno mjesto (gore pri porastu, dolje pri padu); pri učitavanju miruje. */
function Count({ value }) {
  const prev = useRef(value)
  const [roll, setRoll] = useState(null) // { key, dir } – postoji tek nakon prve promjene
  // smjer se određuje u efektu (ne u renderu – StrictMode renderira dvaput),
  // a layout efekt radi prije iscrtavanja pa nova brojka ne bljesne pa skoči
  useLayoutEffect(() => {
    if (value === prev.current) return
    setRoll({ key: value, dir: value > prev.current ? 'up' : 'down' })
    prev.current = value
  }, [value])
  return (
    <span className="count" aria-live="polite">
      <span key={roll?.key ?? 'init'} className={roll ? `count-roll count-${roll.dir}` : undefined}>{value}</span>
    </span>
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
              {c.isOfficial && <span className="official-mark"><Icon name="check" size={14} /> Službeni odgovor</span>}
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
      onChange(Boolean(body.status))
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
      <h3><Icon name="wrench" /> Obrada prijave</h3>
      <Field label="Promijeni status" name="st" error={errors.status}>
        <select id="st" value={status} onChange={(e) => setStatus(e.target.value)}>
          <option value="">— odaberite —</option>
          {report.allowedTransitions.map((s) => <option key={s} value={s}>{STATUS[s].label}</option>)}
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
        <Icon name="camera" size={18} /> Dodaj fotografiju rješenja
        <input type="file" accept="image/jpeg,image/png,image/webp" multiple hidden onChange={upload} />
      </label>
      {errors._ && <div className="alert alert-error">{errors._}</div>}
    </div>
  )
}
