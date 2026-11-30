import { useState } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { Field, FormError } from '../components/ui'
import { useAuth } from '../context/AuthContext'
import { useToast } from '../context/ToastContext'

export function Login() {
  const { login } = useAuth()
  const toast = useToast()
  const navigate = useNavigate()
  const location = useLocation()
  const [form, setForm] = useState({ email: '', password: '' })
  const [errors, setErrors] = useState({})
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)

  const submit = async (e) => {
    e.preventDefault()
    const v = {}
    if (!/^\S+@\S+\.\S+$/.test(form.email)) v.email = 'Unesite ispravnu e-mail adresu.'
    if (!form.password) v.password = 'Unesite lozinku.'
    setErrors(v)
    setError(null)
    if (Object.keys(v).length) return
    setBusy(true)
    try {
      const user = await login(form.email.trim(), form.password)
      toast(`Dobro došli, ${user.firstName}!`)
      navigate(location.state?.from ?? '/', { replace: true })
    } catch (err) {
      setErrors(err.details ?? {})
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="container section narrow">
      <form className="card pad auth-card" onSubmit={submit} noValidate>
        <h1>Prijava</h1>
        <p className="muted">Prijavite se kako biste prijavljivali probleme i pratili njihovo rješavanje.</p>
        <FormError error={error} />
        <Field label="E-mail" name="email" error={errors.email} required>
          <input id="email" type="email" autoComplete="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} aria-invalid={!!errors.email} />
        </Field>
        <Field label="Lozinka" name="password" error={errors.password} required>
          <input id="password" type="password" autoComplete="current-password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} aria-invalid={!!errors.password} />
        </Field>
        <button className="btn btn-primary btn-block" disabled={busy}>{busy ? 'Prijava…' : 'Prijavi se'}</button>
        <p className="center muted">Nemate račun? <Link to="/registracija">Registrirajte se</Link></p>
      </form>
    </div>
  )
}

export function Register() {
  const { register } = useAuth()
  const toast = useToast()
  const navigate = useNavigate()
  const [form, setForm] = useState({ firstName: '', lastName: '', email: '', neighborhood: '', password: '', passwordConfirm: '' })
  const [errors, setErrors] = useState({})
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })

  const strength = (() => {
    const p = form.password
    let s = 0
    if (p.length >= 8) s++
    if (p.length >= 12) s++
    if (/\d/.test(p) && /[a-zA-Z]/.test(p)) s++
    if (/[^a-zA-Z0-9]/.test(p)) s++
    return s
  })()

  const submit = async (e) => {
    e.preventDefault()
    const v = {}
    if (form.firstName.trim().length < 2) v.firstName = 'Ime mora imati najmanje 2 znaka.'
    if (form.lastName.trim().length < 2) v.lastName = 'Prezime mora imati najmanje 2 znaka.'
    if (!/^\S+@\S+\.\S+$/.test(form.email)) v.email = 'Unesite ispravnu e-mail adresu.'
    if (form.password.length < 8) v.password = 'Lozinka mora imati najmanje 8 znakova.'
    else if (!/\d/.test(form.password) || !/[a-zA-ZčćžšđČĆŽŠĐ]/.test(form.password)) v.password = 'Lozinka mora sadržavati slovo i znamenku.'
    if (form.password !== form.passwordConfirm) v.passwordConfirm = 'Lozinke se ne podudaraju.'
    setErrors(v)
    setError(null)
    if (Object.keys(v).length) return
    setBusy(true)
    try {
      const payload = { ...form, email: form.email.trim(), neighborhood: form.neighborhood.trim() || null }
      const user = await register(payload)
      toast(`Račun je izrađen. Dobro došli, ${user.firstName}!`)
      navigate('/profil')
    } catch (err) {
      setErrors(err.details ?? {})
      setError(err)
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="container section narrow">
      <form className="card pad auth-card" onSubmit={submit} noValidate>
        <h1>Registracija</h1>
        <p className="muted">Registracija je besplatna. Svi novi računi dobivaju ulogu registriranog korisnika.</p>
        <FormError error={error} />
        <div className="grid grid-2 tight">
          <Field label="Ime" name="firstName" error={errors.firstName} required>
            <input id="firstName" autoComplete="given-name" value={form.firstName} onChange={set('firstName')} maxLength={60} aria-invalid={!!errors.firstName} />
          </Field>
          <Field label="Prezime" name="lastName" error={errors.lastName} required>
            <input id="lastName" autoComplete="family-name" value={form.lastName} onChange={set('lastName')} maxLength={60} aria-invalid={!!errors.lastName} />
          </Field>
        </div>
        <Field label="E-mail" name="email" error={errors.email} required>
          <input id="email" type="email" autoComplete="email" value={form.email} onChange={set('email')} maxLength={190} aria-invalid={!!errors.email} />
        </Field>
        <Field label="Kvart" name="neighborhood" error={errors.neighborhood} hint="Neobavezno – prikazuje se uz vaše ime na ljestvici.">
          <input id="neighborhood" value={form.neighborhood} onChange={set('neighborhood')} maxLength={100} />
        </Field>
        <Field label="Lozinka" name="password" error={errors.password} hint="Najmanje 8 znakova, barem jedno slovo i jedna znamenka." required>
          <input id="password" type="password" autoComplete="new-password" value={form.password} onChange={set('password')} maxLength={72} aria-invalid={!!errors.password} />
        </Field>
        {form.password && <div className="strength" data-s={strength} aria-label={`Jačina lozinke ${strength} od 4`}><span /><span /><span /><span /></div>}
        <Field label="Ponovite lozinku" name="passwordConfirm" error={errors.passwordConfirm} required>
          <input id="passwordConfirm" type="password" autoComplete="new-password" value={form.passwordConfirm} onChange={set('passwordConfirm')} maxLength={72} aria-invalid={!!errors.passwordConfirm} />
        </Field>
        <button className="btn btn-primary btn-block" disabled={busy}>{busy ? 'Izrada računa…' : 'Registriraj se'}</button>
        <p className="center muted">Već imate račun? <Link to="/prijava">Prijavite se</Link></p>
      </form>
    </div>
  )
}
