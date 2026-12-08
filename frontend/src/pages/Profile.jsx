import { useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '../api/client'
import { useApi } from '../api/useApi'
import { ReportRows } from '../components/Cards'
import { EmptyState, Field, FormError, Pagination, Spinner } from '../components/ui'
import { useAuth } from '../context/AuthContext'
import { useToast } from '../context/ToastContext'
import { badgeFor, formatDate, ROLE_LABELS, timeAgo } from '../utils/format'

export default function Profile() {
  const { user } = useAuth()
  const [tab, setTab] = useState('prijave')
  const badge = badgeFor(user.points)
  const next = badge.next

  return (
    <div className="container section">
      <header className="profile-head card pad">
        <span className="avatar avatar-lg" aria-hidden="true">{user.firstName[0]}{user.lastName[0]}</span>
        <div>
          <h1>{user.firstName} {user.lastName}</h1>
          <p className="muted">{user.email} · {ROLE_LABELS[user.role]} · {user.neighborhood ?? 'kvart nije naveden'} · član od {formatDate(user.createdAt)}</p>
        </div>
        <div className="badge-box" title={next ? `Još ${next - user.points} bodova do sljedeće značke` : 'Najviša značka!'}>
          <strong>{badge.name}</strong>
          <small className="muted">{user.points} bodova</small>
          {next && <div className="progress"><div style={{ width: `${(user.points / next) * 100}%` }} /></div>}
        </div>
      </header>

      <div className="tabs" role="tablist">
        {[['prijave', 'Moje prijave'], ['obavijesti', 'Obavijesti'], ['podaci', 'Osobni podaci'], ['lozinka', 'Promjena lozinke']].map(([k, label]) => (
          <button key={k} role="tab" aria-selected={tab === k} className={tab === k ? 'active' : ''} onClick={() => setTab(k)}>{label}</button>
        ))}
      </div>

      {tab === 'prijave' && <MyReports />}
      {tab === 'obavijesti' && <MyNotifications />}
      {tab === 'podaci' && <ProfileForm />}
      {tab === 'lozinka' && <PasswordForm />}
    </div>
  )
}

function MyReports() {
  const [page, setPage] = useState(1)
  const { data, meta, loading } = useApi(`/prijave?moje=1&perPage=9&page=${page}`)
  if (loading) return <Spinner />
  if (!data?.length) return <EmptyState icon="inbox" title="Još niste ništa prijavili" action={<Link to="/prijave/nova" className="btn btn-primary">Prijavi prvi problem</Link>} />
  return <><ReportRows reports={data} /><Pagination meta={meta} onPage={setPage} /></>
}

function MyNotifications() {
  const { data, loading } = useApi('/notifikacije')
  if (loading) return <Spinner />
  if (!data?.length) return <EmptyState icon="bell" title="Nema obavijesti">Obavijesti stižu kad se promijeni status prijave koju pratite.</EmptyState>
  return (
    <ul className="card notif-list">
      {data.map((n) => (
        <li key={n.id} className={n.isRead ? '' : 'unread'}>
          {n.reportId ? <Link to={`/prijave/${n.reportId}`}>{n.message}</Link> : n.message}
          <small className="muted">{timeAgo(n.createdAt)}</small>
        </li>
      ))}
    </ul>
  )
}

function ProfileForm() {
  const { user, setUser } = useAuth()
  const toast = useToast()
  const [form, setForm] = useState({ firstName: user.firstName, lastName: user.lastName, neighborhood: user.neighborhood ?? '', emailNotifications: user.emailNotifications ?? true })
  const [errors, setErrors] = useState({})
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)

  const submit = async (e) => {
    e.preventDefault()
    setBusy(true)
    setError(null)
    try {
      const json = await api('/profil', { method: 'PATCH', body: { ...form, neighborhood: form.neighborhood.trim() || null } })
      setUser(json.data)
      setErrors({})
      toast('Podaci su spremljeni.')
    } catch (err) {
      setErrors(err.details ?? {})
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  return (
    <form className="card pad narrow-form" onSubmit={submit} noValidate>
      <FormError error={error} />
      <Field label="Ime" name="pf-first" error={errors.firstName} required><input id="pf-first" value={form.firstName} maxLength={60} onChange={(e) => setForm({ ...form, firstName: e.target.value })} /></Field>
      <Field label="Prezime" name="pf-last" error={errors.lastName} required><input id="pf-last" value={form.lastName} maxLength={60} onChange={(e) => setForm({ ...form, lastName: e.target.value })} /></Field>
      <Field label="Kvart" name="pf-hood" error={errors.neighborhood}><input id="pf-hood" value={form.neighborhood} maxLength={100} onChange={(e) => setForm({ ...form, neighborhood: e.target.value })} /></Field>
      <Field label="E-mail" name="pf-email" hint="E-mail adresa ne može se promijeniti."><input id="pf-email" value={user.email} disabled /></Field>
      <label className="check profile-check">
        <input type="checkbox" checked={form.emailNotifications} onChange={(e) => setForm({ ...form, emailNotifications: e.target.checked })} />
        Obavijesti e-poštom
        <small className="muted">Potvrda nove prijave i svaka promjena statusa prijava koje pratite.</small>
      </label>
      <button className="btn btn-primary" disabled={busy}>Spremi promjene</button>
    </form>
  )
}

function PasswordForm() {
  const toast = useToast()
  const { refresh } = useAuth()
  const empty = { currentPassword: '', newPassword: '', newPasswordConfirm: '' }
  const [form, setForm] = useState(empty)
  const [errors, setErrors] = useState({})
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)

  const submit = async (e) => {
    e.preventDefault()
    const v = {}
    if (!form.currentPassword) v.currentPassword = 'Unesite trenutnu lozinku.'
    if (form.newPassword.length < 8) v.newPassword = 'Nova lozinka mora imati najmanje 8 znakova.'
    if (form.newPassword !== form.newPasswordConfirm) v.newPasswordConfirm = 'Lozinke se ne podudaraju.'
    setErrors(v)
    setError(null)
    if (Object.keys(v).length) return
    setBusy(true)
    try {
      await api('/profil/lozinka', { method: 'PATCH', body: form })
      await refresh()
      setForm(empty)
      toast('Lozinka je promijenjena. Ostale prijavljene sesije su odjavljene.')
    } catch (err) {
      setErrors(err.details ?? {})
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  return (
    <form className="card pad narrow-form" onSubmit={submit} noValidate>
      <FormError error={error} />
      <Field label="Trenutna lozinka" name="cp" error={errors.currentPassword} required><input id="cp" type="password" autoComplete="current-password" value={form.currentPassword} onChange={(e) => setForm({ ...form, currentPassword: e.target.value })} /></Field>
      <Field label="Nova lozinka" name="np" error={errors.newPassword} hint="Najmanje 8 znakova, slovo i znamenka." required><input id="np" type="password" autoComplete="new-password" value={form.newPassword} onChange={(e) => setForm({ ...form, newPassword: e.target.value })} /></Field>
      <Field label="Ponovite novu lozinku" name="npc" error={errors.newPasswordConfirm} required><input id="npc" type="password" autoComplete="new-password" value={form.newPasswordConfirm} onChange={(e) => setForm({ ...form, newPasswordConfirm: e.target.value })} /></Field>
      <button className="btn btn-primary" disabled={busy}>Promijeni lozinku</button>
    </form>
  )
}
