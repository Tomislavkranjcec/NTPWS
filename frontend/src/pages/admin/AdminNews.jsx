import { useEffect, useRef, useState } from 'react'
import Icon from '../../components/Icon'
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { api, qs } from '../../api/client'
import { useApi } from '../../api/useApi'
import RichTextEditor from '../../components/RichTextEditor'
import { ConfirmDialog, EmptyState, ErrorState, Field, FormError, NewsStatusBadge, Pagination, Spinner } from '../../components/ui'
import { useAuth } from '../../context/AuthContext'
import { useToast } from '../../context/ToastContext'
import { formatDateTime, NEWS_STATUS } from '../../utils/format'

export function AdminNewsList() {
  const { can } = useAuth()
  const toast = useToast()
  const [params, setParams] = useSearchParams()
  const status = params.get('status') ?? ''
  const q = params.get('q') ?? ''
  const page = Number(params.get('page') ?? 1)
  const [search, setSearch] = useState(q)
  const { data, meta, loading, error, reload } = useApi('/admin/vijesti' + qs({ status, q, page }))
  const [toDelete, setToDelete] = useState(null)
  const [busy, setBusy] = useState(false)

  const update = (changes) => {
    const next = new URLSearchParams(params)
    Object.entries(changes).forEach(([k, v]) => (v ? next.set(k, v) : next.delete(k)))
    if (!('page' in changes)) next.delete('page')
    setParams(next)
  }

  const setStatus = async (n, newStatus) => {
    try {
      await api(`/vijesti/${n.id}`, { method: 'PATCH', body: { status: newStatus } })
      toast(newStatus === 'published' ? 'Vijest je objavljena.' : newStatus === 'withdrawn' ? 'Vijest je povučena iz javnog prikaza.' : 'Vijest je vraćena u nacrt.')
      reload()
    } catch (e) {
      toast(e.message, 'error')
    }
  }

  const remove = async () => {
    setBusy(true)
    try {
      await api(`/vijesti/${toDelete.id}`, { method: 'DELETE' })
      toast('Vijest je obrisana.')
      setToDelete(null)
      reload()
    } catch (e) {
      toast(e.message, 'error')
    } finally {
      setBusy(false)
    }
  }

  const counts = meta?.statusCounts
  return (
    <>
      <div className="row-between">
        <h1>Vijesti {!can('news.edit_any') && <small className="muted">(vaše)</small>}</h1>
        <Link to="/admin/vijesti/nova" className="btn btn-primary">+ Nova vijest</Link>
      </div>
      <div className="tabs" role="tablist">
        <button role="tab" aria-selected={!status} className={!status ? 'active' : ''} onClick={() => update({ status: '' })}>Sve</button>
        {Object.entries(NEWS_STATUS).map(([k, s]) => (
          <button key={k} role="tab" aria-selected={status === k} className={status === k ? 'active' : ''} onClick={() => update({ status: k })}>
            {s.label} {counts && <span className="muted">({counts[k]})</span>}
          </button>
        ))}
      </div>
      <form className="toolbar" onSubmit={(e) => { e.preventDefault(); update({ q: search.trim() }) }} role="search">
        <input type="search" placeholder="Pretraži naslov ili sadržaj…" value={search} onChange={(e) => setSearch(e.target.value)} aria-label="Pretraži vijesti" />
        <button className="btn btn-outline">Traži</button>
      </form>

      {loading && <Spinner />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data?.length === 0 && <EmptyState icon="news" title="Nema vijesti" action={<Link to="/admin/vijesti/nova" className="btn btn-primary">Napiši vijest</Link>} />}
      {data?.length > 0 && (
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>Naslov</th><th>Kategorija</th><th>Status</th><th>Autor</th><th>Izmijenjeno</th><th>Radnje</th></tr></thead>
            <tbody>
              {data.map((n) => {
                const scheduled = n.status === 'published' && n.publishedAt && new Date(n.publishedAt) > new Date()
                return (
                  <tr key={n.id}>
                    <td><Link to={`/admin/vijesti/${n.id}`}><strong>{n.title}</strong></Link>{n.isFeatured && <span className="chip chip-accent"><Icon name="star" size={15} title="Istaknuto" /></span>}</td>
                    <td>{n.category.name}</td>
                    <td><NewsStatusBadge status={n.status} />{scheduled && <small className="muted block">zakazano {formatDateTime(n.publishedAt)}</small>}</td>
                    <td>{n.author.name}</td>
                    <td><small>{formatDateTime(n.updatedAt)}</small>{n.updatedBy && <small className="muted block">{n.updatedBy}</small>}</td>
                    <td className="actions">
                      <Link to={`/admin/vijesti/${n.id}`} className="btn btn-sm btn-ghost">Uredi</Link>
                      {n.status !== 'published' && <button className="btn btn-sm btn-outline" onClick={() => setStatus(n, 'published')}>Objavi</button>}
                      {n.status === 'published' && <button className="btn btn-sm btn-outline" onClick={() => setStatus(n, 'withdrawn')}>Povuci</button>}
                      {n.status === 'published' && !scheduled && <a className="btn btn-sm btn-ghost" href={`/vijesti/${n.slug}`} target="_blank" rel="noreferrer">Pogledaj <Icon name="external" size={15} /></a>}
                      <button className="btn btn-sm btn-danger" onClick={() => setToDelete(n)}>Obriši</button>
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
      )}
      <Pagination meta={meta} onPage={(p) => update({ page: String(p) })} />
      <ConfirmDialog open={!!toDelete} title="Obrisati vijest?" danger confirmLabel="Obriši trajno" busy={busy} onConfirm={remove} onCancel={() => setToDelete(null)}>
        Vijest „{toDelete?.title}” i njezina slika bit će trajno obrisane. Ako je želite samo ukloniti iz javnog prikaza, odaberite „Povuci”.
      </ConfirmDialog>
    </>
  )
}

const toLocalInput = (iso) => {
  if (!iso) return ''
  const d = new Date(iso)
  const pad = (n) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`
}

export function AdminNewsEdit() {
  const { id } = useParams()
  const isNew = !id
  const navigate = useNavigate()
  const toast = useToast()
  const categories = useApi('/kategorije')
  const existing = useApi(isNew ? null : `/admin/vijesti/${id}`, { enabled: !isNew })
  const [form, setForm] = useState({ title: '', summary: '', content: '', categoryId: '', isFeatured: false, publishedAt: '' })
  const [news, setNews] = useState(null)
  const [errors, setErrors] = useState({})
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const [pendingImage, setPendingImage] = useState(null)
  const fileRef = useRef(null)

  useEffect(() => {
    if (existing.data) {
      const n = existing.data
      setNews(n)
      setForm({ title: n.title, summary: n.summary, content: n.content, categoryId: String(n.category.id), isFeatured: n.isFeatured, publishedAt: toLocalInput(n.publishedAt) })
    }
  }, [existing.data])

  if (!isNew && existing.loading) return <Spinner />
  if (!isNew && existing.error) return <ErrorState error={existing.error} />

  const set = (k) => (e) => setForm((f) => ({ ...f, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value }))

  const validate = () => {
    const v = {}
    if (form.title.trim().length < 5) v.title = 'Naslov mora imati najmanje 5 znakova.'
    if (form.summary.trim().length < 10) v.summary = 'Sažetak mora imati najmanje 10 znakova.'
    if (form.content.replace(/<[^>]+>/g, '').trim().length < 20) v.content = 'Sadržaj mora imati najmanje 20 znakova teksta.'
    if (!form.categoryId) v.categoryId = 'Odaberite kategoriju.'
    return v
  }

  const save = async (status) => {
    const v = validate()
    setErrors(v)
    setError(null)
    if (Object.keys(v).length) return
    setBusy(true)
    const body = {
      title: form.title.trim(), summary: form.summary.trim(), content: form.content, categoryId: Number(form.categoryId),
      isFeatured: form.isFeatured, publishedAt: form.publishedAt ? new Date(form.publishedAt).toISOString() : null,
    }
    if (status) body.status = status
    try {
      let json
      if (isNew) {
        if (!body.publishedAt) delete body.publishedAt
        json = await api('/vijesti', { method: 'POST', body })
        if (pendingImage) {
          const fd = new FormData()
          fd.append('image', pendingImage)
          try {
            json = await api(`/vijesti/${json.data.id}/slika`, { method: 'POST', form: fd })
          } catch (e) {
            toast(`Vijest je spremljena, ali slika nije: ${e.message}`, 'error')
          }
        }
      } else {
        json = await api(`/vijesti/${id}`, { method: 'PATCH', body })
      }
      const s = json.data.status
      toast(s === 'published' ? 'Vijest je objavljena.' : s === 'draft' ? 'Nacrt je spremljen.' : 'Promjene su spremljene.')
      if (isNew) navigate(`/admin/vijesti/${json.data.id}`, { replace: true })
      else setNews(json.data)
    } catch (e) {
      setErrors(e.details ?? {})
      setError(e)
    } finally {
      setBusy(false)
    }
  }

  const uploadImage = async (file) => {
    if (!file) return
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) return setErrors((e) => ({ ...e, image: 'Dopušteni su JPG, PNG i WebP.' }))
    if (file.size > 5 * 1024 * 1024) return setErrors((e) => ({ ...e, image: 'Slika smije imati najviše 5 MB.' }))
    setErrors((e) => ({ ...e, image: undefined }))
    if (isNew) return setPendingImage(file)
    const fd = new FormData()
    fd.append('image', file)
    try {
      const json = await api(`/vijesti/${id}/slika`, { method: 'POST', form: fd })
      setNews(json.data)
      toast(news?.image ? 'Slika je zamijenjena.' : 'Slika je dodana.')
    } catch (e) {
      setErrors((x) => ({ ...x, image: e.details?.image ?? e.message }))
    }
  }

  const removeImage = async () => {
    if (isNew) return setPendingImage(null)
    if (!window.confirm('Ukloniti sliku vijesti?')) return
    try {
      await api(`/vijesti/${id}/slika`, { method: 'DELETE' })
      setNews((n) => ({ ...n, image: null }))
      toast('Slika je uklonjena.')
    } catch (e) {
      toast(e.message, 'error')
    }
  }

  const imageUrl = pendingImage ? URL.createObjectURL(pendingImage) : news?.image?.url
  const status = news?.status ?? 'draft'

  return (
    <>
      <div className="row-between">
        <h1>{isNew ? 'Nova vijest' : 'Uređivanje vijesti'}</h1>
        {news && <NewsStatusBadge status={status} />}
      </div>
      {news && <p className="muted small">Izrađeno {formatDateTime(news.createdAt)} · autor {news.author.name} · zadnja izmjena {formatDateTime(news.updatedAt)}{news.updatedBy ? ` (${news.updatedBy})` : ''}</p>}
      <FormError error={error} />
      <div className="editor-grid">
        <div className="card pad">
          <Field label="Naslov" name="title" error={errors.title} required><input id="title" value={form.title} onChange={set('title')} maxLength={200} /></Field>
          <Field label="Sažetak" name="summary" error={errors.summary} hint={`${form.summary.length}/500 – prikazuje se na popisu vijesti`} required>
            <textarea id="summary" rows={3} value={form.summary} onChange={set('summary')} maxLength={500} />
          </Field>
          <Field label="Sadržaj" name="content" error={errors.content} required>
            <RichTextEditor id="content" value={form.content} onChange={(html) => setForm((f) => ({ ...f, content: html }))} invalid={!!errors.content} />
          </Field>
        </div>
        <aside className="card pad editor-side">
          <Field label="Kategorija" name="categoryId" error={errors.categoryId} required>
            <select id="categoryId" value={form.categoryId} onChange={set('categoryId')}>
              <option value="">— odaberite —</option>
              {categories.data?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
          </Field>
          <Field label="Datum objave" name="publishedAt" error={errors.publishedAt} hint="Prazno = odmah pri objavi. Budući datum = zakazana objava.">
            <input id="publishedAt" type="datetime-local" value={form.publishedAt} onChange={set('publishedAt')} />
          </Field>
          <label className="check"><input type="checkbox" checked={form.isFeatured} onChange={set('isFeatured')} /> Istaknuta vijest</label>

          <Field label="Naslovna slika" name="image" error={errors.image} hint="JPG, PNG ili WebP, do 5 MB">
            {imageUrl ? (
              <div className="image-preview">
                <img src={imageUrl} alt="Naslovna slika vijesti" />
                <div className="row-wrap">
                  <button type="button" className="btn btn-sm btn-outline" onClick={() => fileRef.current?.click()}>Zamijeni</button>
                  <button type="button" className="btn btn-sm btn-danger" onClick={removeImage}>Ukloni</button>
                </div>
              </div>
            ) : (
              <button type="button" className="dropzone small" onClick={() => fileRef.current?.click()}><Icon name="image" /> Odaberi sliku</button>
            )}
            <input id="image" ref={fileRef} type="file" accept="image/jpeg,image/png,image/webp" hidden onChange={(e) => { uploadImage(e.target.files[0]); e.target.value = '' }} />
          </Field>

          <div className="stack">
            <button className="btn btn-primary" disabled={busy} onClick={() => save('published')}>{status === 'published' ? 'Spremi i ostavi objavljeno' : 'Objavi'}</button>
            <button className="btn btn-outline" disabled={busy} onClick={() => save(isNew ? 'draft' : undefined)}>{isNew ? 'Spremi nacrt' : 'Spremi promjene'}</button>
            {!isNew && status === 'published' && <button className="btn btn-ghost" disabled={busy} onClick={() => save('withdrawn')}>Povuci iz javnog prikaza</button>}
            {!isNew && status !== 'draft' && <button className="btn btn-ghost" disabled={busy} onClick={() => save('draft')}>Vrati u nacrt</button>}
            <Link to="/admin/vijesti" className="btn btn-ghost"><Icon name="arrowLeft" size={18} /> Natrag na popis</Link>
          </div>
        </aside>
      </div>
    </>
  )
}
