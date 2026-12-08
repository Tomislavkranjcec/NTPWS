import { useState } from 'react'
import Icon, { CATEGORY_GLYPHS, categoryIconName } from '../../components/Icon'
import { Link, useSearchParams } from 'react-router-dom'
import { api, qs } from '../../api/client'
import { useApi } from '../../api/useApi'
import { ConfirmDialog, EmptyState, ErrorState, Field, Pagination, PriorityBadge, Spinner, StatusBadge } from '../../components/ui'
import { useAuth } from '../../context/AuthContext'
import { useToast } from '../../context/ToastContext'
import { formatDateTime, PRIORITY, reportNo, ROLE_LABELS, STATUS, timeAgo } from '../../utils/format'

function useQueryState() {
  const [params, setParams] = useSearchParams()
  const update = (changes) => {
    const next = new URLSearchParams(params)
    Object.entries(changes).forEach(([k, v]) => (v ? next.set(k, v) : next.delete(k)))
    if (!('page' in changes)) next.delete('page')
    setParams(next)
  }
  return [params, update]
}

// ========================================================================
// Kategorije vijesti
// ========================================================================
export function AdminNewsCategories() {
  const toast = useToast()
  const { data, loading, error, reload } = useApi('/kategorije')
  const [form, setForm] = useState({ name: '', description: '' })
  const [editing, setEditing] = useState(null)
  const [errors, setErrors] = useState({})
  const [toDelete, setToDelete] = useState(null)
  const [busy, setBusy] = useState(false)

  const save = async (e) => {
    e.preventDefault()
    setErrors({})
    try {
      if (editing) {
        await api(`/kategorije/${editing}`, { method: 'PATCH', body: form })
        toast('Kategorija je ažurirana.')
      } else {
        await api('/kategorije', { method: 'POST', body: form })
        toast('Kategorija je dodana.')
      }
      setForm({ name: '', description: '' })
      setEditing(null)
      reload()
    } catch (err) {
      setErrors(err.details && Object.keys(err.details).length ? err.details : { name: err.message })
    }
  }

  const remove = async () => {
    setBusy(true)
    try {
      await api(`/kategorije/${toDelete.id}`, { method: 'DELETE' })
      toast('Kategorija je obrisana.')
      reload()
    } catch (err) {
      toast(err.message, 'error') // npr. 409 – kategorija sadrži vijesti
    } finally {
      setBusy(false)
      setToDelete(null)
    }
  }

  return (
    <>
      <h1>Kategorije vijesti</h1>
      <form className="card pad inline-form" onSubmit={save}>
        <Field label="Naziv" name="cn" error={errors.name} required><input id="cn" value={form.name} maxLength={80} onChange={(e) => setForm({ ...form, name: e.target.value })} /></Field>
        <Field label="Opis" name="cd" error={errors.description}><input id="cd" value={form.description} maxLength={255} onChange={(e) => setForm({ ...form, description: e.target.value })} /></Field>
        <div className="row-wrap end">
          <button className="btn btn-primary">{editing ? 'Spremi' : '+ Dodaj'}</button>
          {editing && <button type="button" className="btn btn-ghost" onClick={() => { setEditing(null); setForm({ name: '', description: '' }) }}>Odustani</button>}
        </div>
      </form>
      {loading && <Spinner />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && (
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>Naziv</th><th>Opis</th><th>Vijesti (objavljene / ukupno)</th><th>Radnje</th></tr></thead>
            <tbody>
              {data.map((c) => (
                <tr key={c.id}>
                  <td><strong>{c.name}</strong><small className="muted block">/{c.slug}</small></td>
                  <td>{c.description}</td>
                  <td>{c.newsCount} / {c.totalCount}</td>
                  <td className="actions">
                    <button className="btn btn-sm btn-ghost" onClick={() => { setEditing(c.id); setForm({ name: c.name, description: c.description }) }}>Uredi</button>
                    <button className="btn btn-sm btn-danger" onClick={() => setToDelete(c)} title={c.totalCount > 0 ? 'Kategorija sadrži vijesti' : ''}>Obriši</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <ConfirmDialog open={!!toDelete} title="Obrisati kategoriju?" danger confirmLabel="Obriši" busy={busy} onConfirm={remove} onCancel={() => setToDelete(null)}>
        {toDelete?.totalCount > 0
          ? <>Kategorija „{toDelete?.name}” sadrži {toDelete?.totalCount} vijesti i <strong>neće se moći obrisati</strong> dok ih ne premjestite.</>
          : <>Kategorija „{toDelete?.name}” bit će trajno obrisana.</>}
      </ConfirmDialog>
    </>
  )
}

// ========================================================================
// Kategorije prijava
// ========================================================================
export function AdminReportCategories() {
  const toast = useToast()
  const { data, loading, error, reload } = useApi('/kategorije-prijava?sve=1')
  const empty = { name: '', description: '', color: '#1f6b46', icon: 'dots', department: '', departmentEmail: '', isActive: true }
  const [form, setForm] = useState(empty)
  const [editing, setEditing] = useState(null)
  const [errors, setErrors] = useState({})

  const save = async (e) => {
    e.preventDefault()
    setErrors({})
    try {
      await api(editing ? `/kategorije-prijava/${editing}` : '/kategorije-prijava', { method: editing ? 'PATCH' : 'POST', body: form })
      toast(editing ? 'Kategorija je ažurirana.' : 'Kategorija je dodana.')
      setForm(empty)
      setEditing(null)
      reload()
    } catch (err) {
      setErrors(err.details && Object.keys(err.details).length ? err.details : { name: err.message })
    }
  }

  const toggle = async (c) => {
    try {
      await api(`/kategorije-prijava/${c.id}`, { method: 'PATCH', body: { isActive: !c.isActive } })
      reload()
    } catch (err) {
      toast(err.message, 'error')
    }
  }

  const remove = async (c) => {
    if (!window.confirm(`Obrisati kategoriju „${c.name}”?`)) return
    try {
      await api(`/kategorije-prijava/${c.id}`, { method: 'DELETE' })
      toast('Kategorija je obrisana.')
      reload()
    } catch (err) {
      toast(err.message, 'error')
    }
  }

  const set = (k) => (e) => setForm({ ...form, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })

  return (
    <>
      <h1>Kategorije prijava</h1>
      <form className="card pad grid grid-3 tight" onSubmit={save}>
        <Field label="Naziv" name="rn" error={errors.name} required><input id="rn" value={form.name} maxLength={80} onChange={set('name')} /></Field>
        <Field label="Nadležna služba" name="rd" error={errors.department}><input id="rd" value={form.department} maxLength={120} onChange={set('department')} /></Field>
        <Field label="E-pošta službe" name="rde" error={errors.departmentEmail} hint="Nova prijava iz ove kategorije stiže na ovu adresu."><input id="rde" type="email" value={form.departmentEmail ?? ''} maxLength={190} onChange={set('departmentEmail')} /></Field>
        <Field label="Opis" name="rds" error={errors.description}><input id="rds" value={form.description} maxLength={255} onChange={set('description')} /></Field>
        <div className={`field ${errors.icon ? 'has-error' : ''}`}>
          <span className="field-label" id="ri-label">Ikona</span>
          <div className="glyph-picker" role="radiogroup" aria-labelledby="ri-label" style={{ '--c': form.color }}>
            {CATEGORY_GLYPHS.map(([k, label]) => (
              <label key={k} className={`glyph-option ${form.icon === k ? 'selected' : ''}`} title={label}>
                <input type="radio" name="ri" value={k} checked={form.icon === k} onChange={set('icon')} />
                <Icon name={k} size={22} /><span className="sr-only">{label}</span>
              </label>
            ))}
          </div>
          {errors.icon && <small className="field-error" role="alert">{errors.icon}</small>}
        </div>
        <Field label="Boja" name="rc" error={errors.color}><input id="rc" type="color" value={form.color} onChange={set('color')} /></Field>
        <div className="field">
          <label className="check"><input type="checkbox" checked={form.isActive} onChange={set('isActive')} /> Aktivna (vidljiva u obrascu)</label>
          <div className="row-wrap">
            <button className="btn btn-primary">{editing ? 'Spremi' : '+ Dodaj'}</button>
            {editing && <button type="button" className="btn btn-ghost" onClick={() => { setEditing(null); setForm(empty) }}>Odustani</button>}
          </div>
        </div>
      </form>
      {loading && <Spinner />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && (
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th></th><th>Naziv</th><th>Služba</th><th>Prijave (otvorene)</th><th>Status</th><th>Radnje</th></tr></thead>
            <tbody>
              {data.map((c) => (
                <tr key={c.id} className={c.isActive ? '' : 'muted-row'}>
                  <td><span className="cat-swatch" style={{ '--c': c.color }}><Icon name={categoryIconName(c)} size={18} /></span></td>
                  <td><strong>{c.name}</strong><small className="muted block">{c.description}</small></td>
                  <td>{c.department}{c.departmentEmail && <small className="muted block">{c.departmentEmail}</small>}</td>
                  <td>{c.reportsCount} ({c.openCount})</td>
                  <td>{c.isActive ? 'Aktivna' : 'Neaktivna'}</td>
                  <td className="actions">
                    <button className="btn btn-sm btn-ghost" onClick={() => { setEditing(c.id); setForm({ name: c.name, description: c.description, color: c.color, icon: categoryIconName(c), department: c.department, departmentEmail: c.departmentEmail ?? '', isActive: c.isActive }) }}>Uredi</button>
                    <button className="btn btn-sm btn-outline" onClick={() => toggle(c)}>{c.isActive ? 'Deaktiviraj' : 'Aktiviraj'}</button>
                    <button className="btn btn-sm btn-danger" onClick={() => remove(c)}>Obriši</button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </>
  )
}

// ========================================================================
// Korisnici
// ========================================================================
export function AdminUsers() {
  const toast = useToast()
  const { user: me } = useAuth()
  const [params, update] = useQueryState()
  const q = params.get('q') ?? ''
  const role = params.get('uloga') ?? ''
  const active = params.get('aktivan') ?? ''
  const page = Number(params.get('page') ?? 1)
  const [search, setSearch] = useState(q)
  const roles = useApi('/uloge')
  const cats = useApi('/kategorije-prijava?sve=1')
  const departments = [...new Set((cats.data ?? []).map((c) => c.department).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'hr'))
  const { data, meta, loading, error, reload, setData } = useApi('/korisnici' + qs({ q, uloga: role, aktivan: active, page }))

  const patch = async (u, body, msg) => {
    try {
      const json = await api(`/korisnici/${u.id}`, { method: 'PATCH', body })
      setData((list) => list.map((x) => (x.id === u.id ? json.data : x)))
      toast(msg)
    } catch (err) {
      toast(err.message, 'error')
    }
  }

  return (
    <>
      <h1>Korisnici</h1>
      <div className="filters card">
        <form className="filter-search" onSubmit={(e) => { e.preventDefault(); update({ q: search.trim() }) }} role="search">
          <input type="search" placeholder="Ime, prezime ili e-mail…" value={search} onChange={(e) => setSearch(e.target.value)} aria-label="Pretraži korisnike" />
          <button className="btn btn-primary">Traži</button>
        </form>
        <div className="filter-row">
          <label>Uloga
            <select value={role} onChange={(e) => update({ uloga: e.target.value })}>
              <option value="">Sve</option>
              {roles.data?.map((r) => <option key={r.id} value={r.code}>{r.name}</option>)}
            </select>
          </label>
          <label>Status
            <select value={active} onChange={(e) => update({ aktivan: e.target.value })}>
              <option value="">Svi</option><option value="1">Aktivni</option><option value="0">Deaktivirani</option>
            </select>
          </label>
        </div>
      </div>
      {loading && <Spinner />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data?.length === 0 && <EmptyState icon="users" title="Nema korisnika za odabrane filtre" />}
      {data?.length > 0 && (
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>Korisnik</th><th>Uloga</th><th>Služba</th><th>Status</th><th>Registriran</th><th>Zadnja prijava</th><th>Radnje</th></tr></thead>
            <tbody>
              {data.map((u) => (
                <tr key={u.id} className={u.isActive ? '' : 'muted-row'}>
                  <td><strong>{u.firstName} {u.lastName}</strong>{u.id === me.id && <span className="chip chip-plain">vi</span>}<small className="muted block">{u.email}</small></td>
                  <td>
                    <label className="sr-only" htmlFor={`role-${u.id}`}>Uloga za {u.email}</label>
                    <select id={`role-${u.id}`} value={u.roleId} disabled={u.id === me.id} onChange={(e) => patch(u, { roleId: Number(e.target.value) }, `Uloga korisnika ${u.firstName} je promijenjena.`)}>
                      {roles.data?.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
                    </select>
                  </td>
                  <td>
                    {u.role === 'referent' ? (
                      <>
                        <label className="sr-only" htmlFor={`dep-${u.id}`}>Služba za {u.email}</label>
                        <select id={`dep-${u.id}`} value={u.department ?? ''} onChange={(e) => patch(u, { department: e.target.value }, e.target.value ? `${u.firstName} sada prima prijave službe „${e.target.value}”.` : `${u.firstName} više nije dodijeljen službi.`)}>
                          <option value="">— bez službe —</option>
                          {departments.map((d) => <option key={d} value={d}>{d}</option>)}
                        </select>
                      </>
                    ) : <span className="muted">—</span>}
                  </td>
                  <td>{u.isActive ? <span className="badge" style={{ '--c': 'var(--st-rijesena)' }}>Aktivan</span> : <span className="badge" style={{ '--c': 'var(--muted)' }}>Deaktiviran</span>}</td>
                  <td><small>{formatDateTime(u.createdAt)}</small></td>
                  <td><small>{u.lastLoginAt ? timeAgo(u.lastLoginAt) : '—'}</small></td>
                  <td className="actions">
                    {u.id !== me.id && (u.isActive
                      ? <button className="btn btn-sm btn-danger" onClick={() => window.confirm(`Deaktivirati račun ${u.email}? Korisnik će odmah biti odjavljen.`) && patch(u, { isActive: false }, 'Račun je deaktiviran.')}>Deaktiviraj</button>
                      : <button className="btn btn-sm btn-outline" onClick={() => patch(u, { isActive: true }, 'Račun je aktiviran.')}>Aktiviraj</button>)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <Pagination meta={meta} onPage={(p) => update({ page: String(p) })} />
      <details className="card pad small">
        <summary>Opis uloga</summary>
        <ul>{roles.data?.map((r) => <li key={r.id}><strong>{ROLE_LABELS[r.code] ?? r.name}</strong> – {r.description}</li>)}</ul>
      </details>
    </>
  )
}

// ========================================================================
// Red prijava (referent / administrator)
// ========================================================================
export function AdminReports() {
  const [params, update] = useQueryState()
  const { user: me } = useAuth()
  const f = {
    status: params.get('status') ?? 'otvorene', prioritet: params.get('prioritet') ?? '', kategorija: params.get('kategorija') ?? '',
    dodijeljene: params.get('dodijeljene') ?? '', sort: params.get('sort') ?? 'priority', q: params.get('q') ?? '',
    // referent sa službom zadano vidi prijave svoje službe
    sluzba: params.get('sluzba') ?? (me?.department ? 'moja' : 'sve'),
  }
  const page = Number(params.get('page') ?? 1)
  const categories = useApi('/kategorije-prijava?sve=1')
  const { data, meta, loading, error, reload } = useApi('/prijave' + qs({ ...f, status: f.status === 'sve' ? '' : f.status, sluzba: f.sluzba === 'moja' ? 'moja' : '', page, perPage: 20 }))

  return (
    <>
      <h1>Red prijava</h1>
      <div className="filters card">
        <div className="filter-row">
          <label>Status
            <select value={f.status} onChange={(e) => update({ status: e.target.value })}>
              <option value="otvorene">Otvorene</option>
              <option value="sve">Sve</option>
              {Object.entries(STATUS).map(([k, s]) => <option key={k} value={k}>{s.label}</option>)}
            </select>
          </label>
          <label>Prioritet
            <select value={f.prioritet} onChange={(e) => update({ prioritet: e.target.value })}>
              <option value="">Svi</option>
              {Object.entries(PRIORITY).map(([k, p]) => <option key={k} value={k}>{p.label}</option>)}
            </select>
          </label>
          <label>Kategorija
            <select value={f.kategorija} onChange={(e) => update({ kategorija: e.target.value })}>
              <option value="">Sve</option>
              {categories.data?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
          </label>
          <label>Poredak
            <select value={f.sort} onChange={(e) => update({ sort: e.target.value })}>
              <option value="priority">Prioritet</option>
              <option value="oldest">Najstarije prvo</option>
              <option value="votes">Najviše glasova</option>
              <option value="newest">Najnovije</option>
            </select>
          </label>
          {me?.department && (
            <label className="check"><input type="checkbox" checked={f.sluzba === 'moja'} onChange={(e) => update({ sluzba: e.target.checked ? 'moja' : 'sve' })} /> Samo moja služba <small className="muted">({me.department})</small></label>
          )}
          <label className="check"><input type="checkbox" checked={f.dodijeljene === '1'} onChange={(e) => update({ dodijeljene: e.target.checked ? '1' : '' })} /> Dodijeljene meni</label>
        </div>
      </div>
      {loading && <Spinner />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data?.length === 0 && <EmptyState icon="check" title="Nema prijava za obradu">Sve je riješeno – ili promijenite filtre.</EmptyState>}
      {data?.length > 0 && (
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>#</th><th>Prijava</th><th>Status</th><th>Prioritet</th><th>Glasovi</th><th>Dodijeljeno</th><th>Starost</th></tr></thead>
            <tbody>
              {data.map((r) => {
                const ageDays = (Date.now() - new Date(r.createdAt)) / 86400000
                return (
                  <tr key={r.id}>
                    <td className="num"><strong>{reportNo(r.id)}</strong></td>
                    <td><Link to={`/prijave/${r.id}`}><strong>{r.title}</strong></Link><small className="muted block">{r.location.address}</small></td>
                    <td><StatusBadge status={r.status} /></td>
                    <td><PriorityBadge priority={r.priority} /></td>
                    <td>{r.votesCount}</td>
                    <td>{r.assignedTo?.name ?? <span className="muted">—</span>}</td>
                    <td className={ageDays > 7 && ['nova', 'potvrdena', 'u_tijeku'].includes(r.status) ? 'overdue' : ''}>{timeAgo(r.createdAt)}</td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
      )}
      <Pagination meta={meta} onPage={(p) => update({ page: String(p) })} />
    </>
  )
}

// ========================================================================
// Zapisnik aktivnosti
// ========================================================================
export function AdminActivity() {
  const [page, setPage] = useState(1)
  const { data, meta, loading, error, reload } = useApi(`/admin/aktivnosti?page=${page}`)
  return (
    <>
      <h1>Zapisnik aktivnosti</h1>
      {loading && <Spinner />}
      {error && <ErrorState error={error} onRetry={reload} />}
      {data && (
        <div className="table-wrap">
          <table className="table">
            <thead><tr><th>Vrijeme</th><th>Korisnik</th><th>Radnja</th><th>Zapis</th><th>Detalji</th><th>IP</th></tr></thead>
            <tbody>
              {data.map((a) => (
                <tr key={a.id}>
                  <td><small>{formatDateTime(a.createdAt)}</small></td>
                  <td>{a.user ? a.user.name : <span className="muted">sustav</span>}</td>
                  <td><code>{a.action}</code></td>
                  <td>{a.entityType}{a.entityId ? ` #${a.entityId}` : ''}</td>
                  <td><small>{a.details}</small></td>
                  <td><small className="muted">{a.ip}</small></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <Pagination meta={meta} onPage={setPage} />
    </>
  )
}
