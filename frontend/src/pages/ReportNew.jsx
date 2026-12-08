import { useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { api, ApiError, qs } from '../api/client'
import { useApi } from '../api/useApi'
import Icon, { categoryIconName } from '../components/Icon'
import { LocationPicker } from '../components/Maps'
import { Field, FormError } from '../components/ui'
import { useAuth } from '../context/AuthContext'
import { useToast } from '../context/ToastContext'
import { formatDateTime, reportNo, STATUS, timeAgo } from '../utils/format'

const MAX_FILES = 4
const MAX_BYTES = 5 * 1024 * 1024
const TYPES = ['image/jpeg', 'image/png', 'image/webp']

export default function ReportNew() {
  const { user, ready } = useAuth()
  const navigate = useNavigate()
  const toast = useToast()
  const categories = useApi('/kategorije-prijava')

  const [position, setPosition] = useState(null)
  const [geo, setGeo] = useState({ loading: false, error: null, result: null })
  const [address, setAddress] = useState('')
  const [addressSource, setAddressSource] = useState(null)
  const [search, setSearch] = useState('')
  const [searchResults, setSearchResults] = useState(null)
  const [form, setForm] = useState({ title: '', description: '', categoryId: '', isAnonymous: false, reporterEmail: '', reporterName: '' })
  const [files, setFiles] = useState([])
  const [errors, setErrors] = useState({})
  const [formError, setFormError] = useState(null)
  const [busy, setBusy] = useState(false)
  const [nearby, setNearby] = useState([])
  const [voted, setVoted] = useState({})
  const fileInput = useRef(null)

  // obrnuto geokodiranje preko NAŠEG backenda (koji zove Nominatim)
  useEffect(() => {
    if (!position) return
    const controller = new AbortController()
    setGeo({ loading: true, error: null, result: null })
    api('/geo/adresa' + qs({ lat: position.lat.toFixed(6), lng: position.lng.toFixed(6) }), { signal: controller.signal })
      .then((json) => {
        setGeo({ loading: false, error: null, result: json.data })
        setAddress(json.data.address)
        setAddressSource('geocoder')
      })
      .catch((e) => {
        if (e.name === 'AbortError') return
        setGeo({ loading: false, error: e, result: null })
        setAddressSource('manual')
      })
    return () => controller.abort()
  }, [position])

  // mogući duplikati: otvorene prijave u krugu 150 m (ista kategorija ako je odabrana)
  useEffect(() => {
    if (!position) return
    const t = setTimeout(() => {
      api('/prijave/blizu' + qs({ lat: position.lat.toFixed(6), lng: position.lng.toFixed(6), radius: 150, kategorija: form.categoryId }))
        .then((json) => setNearby(json.data))
        .catch(() => setNearby([]))
    }, 300)
    return () => clearTimeout(t)
  }, [position, form.categoryId])

  useEffect(() => () => files.forEach((f) => URL.revokeObjectURL(f.preview)), [files])

  // bez računa: dovoljna je e-pošta – na nju stižu potvrda s brojem prijave i obavijesti o statusu
  const guest = ready && !user

  const set = (k) => (e) => setForm((f) => ({ ...f, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value }))

  const useMyLocation = () => {
    if (!navigator.geolocation) return toast('Preglednik ne podržava određivanje lokacije.', 'error')
    navigator.geolocation.getCurrentPosition(
      (p) => setPosition({ lat: p.coords.latitude, lng: p.coords.longitude }),
      () => toast('Lokaciju nije moguće odrediti. Označite mjesto na karti.', 'error'),
      { enableHighAccuracy: true, timeout: 10000 }
    )
  }

  const doSearch = async (e) => {
    e.preventDefault()
    if (search.trim().length < 3) return
    setSearchResults({ loading: true })
    try {
      const json = await api('/geo/pretraga' + qs({ q: search.trim() }))
      setSearchResults({ items: json.data.results, fetchedAt: json.data.fetchedAt, cached: json.data.cached })
    } catch (err) {
      setSearchResults({ error: err })
    }
  }

  const addFiles = (list) => {
    const incoming = Array.from(list)
    const problems = []
    const ok = incoming.filter((f) => {
      if (!TYPES.includes(f.type)) { problems.push(`${f.name}: dopušteni su JPG, PNG i WebP`); return false }
      if (f.size > MAX_BYTES) { problems.push(`${f.name}: najviše 5 MB`); return false }
      return true
    })
    const room = MAX_FILES - files.length
    if (ok.length > room) problems.push(`Najviše ${MAX_FILES} fotografije.`)
    setFiles((prev) => [...prev, ...ok.slice(0, room).map((f) => ({ file: f, preview: URL.createObjectURL(f) }))])
    setErrors((e) => ({ ...e, images: problems.length ? problems.join(' · ') : undefined }))
  }

  const vote = async (id) => {
    try {
      await api(`/prijave/${id}/glas`, { method: 'POST' })
      setVoted((v) => ({ ...v, [id]: true }))
      setNearby((list) => list.map((n) => (n.id === id ? { ...n, votesCount: n.votesCount + 1 } : n)))
      toast('Hvala! Vaš glas je zabilježen i pratit ćete tu prijavu.')
    } catch (e) {
      toast(e.message, 'error')
    }
  }

  const validate = () => {
    const e = {}
    if (!position) e.location = 'Označite lokaciju problema na karti.'
    if (form.title.trim().length < 5) e.title = 'Naslov mora imati najmanje 5 znakova.'
    if (form.description.trim().length < 10) e.description = 'Opis mora imati najmanje 10 znakova.'
    if (!form.categoryId) e.categoryId = 'Odaberite kategoriju.'
    if (guest && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.reporterEmail.trim())) e.reporterEmail = 'Upišite e-poštu na koju ćemo poslati potvrdu i obavijesti.'
    return e
  }

  const submit = async (e) => {
    e.preventDefault()
    setFormError(null)
    const clientErrors = validate()
    setErrors(clientErrors)
    if (Object.keys(clientErrors).length) {
      document.querySelector('.has-error, .location-error')?.scrollIntoView({ behavior: 'smooth', block: 'center' })
      return
    }
    setBusy(true)
    try {
      const json = await api('/prijave', {
        method: 'POST',
        body: {
          title: form.title.trim(),
          description: form.description.trim(),
          categoryId: Number(form.categoryId),
          lat: Number(position.lat.toFixed(6)),
          lng: Number(position.lng.toFixed(6)),
          address: address.trim() || null,
          addressSource: address.trim() ? addressSource ?? 'manual' : null,
          isAnonymous: guest ? false : form.isAnonymous,
          ...(guest ? { reporterEmail: form.reporterEmail.trim(), reporterName: form.reporterName.trim() || null } : {}),
        },
      })
      const id = json.data.id
      if (files.length) {
        const fd = new FormData()
        files.forEach((f) => fd.append('images[]', f.file))
        fd.append('kind', 'prijava')
        try {
          await api(`/prijave/${id}/slike`, { method: 'POST', form: fd, headers: json.data.guestToken ? { 'X-Report-Token': json.data.guestToken } : undefined })
        } catch (err) {
          toast(`Prijava je spremljena, ali fotografije nisu: ${err.message}`, 'error')
        }
      }
      toast(`Prijava ${reportNo(id)} je poslana. Potvrdu s brojem prijave poslali smo na ${guest ? form.reporterEmail.trim() : 'vašu e-poštu'}.`)
      navigate(`/prijave/${id}`, { state: { justFiled: true } })
    } catch (err) {
      if (err instanceof ApiError && err.details) setErrors(err.details)
      setFormError(err)
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="container section">
      <header className="page-head">
        <h1>Prijavi komunalni problem</h1>
        <p className="muted">Tri koraka: lokacija, opis i fotografije. Polja označena * su obavezna.</p>
      </header>

      <form className="report-form" onSubmit={submit} noValidate>
        <section className="card form-part" aria-labelledby="part-1">
          <header className="form-part-head">
            <span className="step-n">1</span>
            <h2 id="part-1">Gdje je problem? <span className="req">*</span></h2>
            <p>Kliknite na kartu ili povucite oznaku na točno mjesto problema.</p>
          </header>
          <div className="form-part-body">
          <div className="loc-tools">
            <div className="inline-search" role="search">
              <label htmlFor="addr-q" className="sr-only">Pretraži adresu</label>
              <input id="addr-q" type="search" value={search} onChange={(e) => setSearch(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && doSearch(e)} placeholder="Upišite adresu, npr. Ilica 10" />
              <button type="button" className="btn btn-outline" onClick={doSearch}><Icon name="search" size={18} /> Traži</button>
            </div>
            <button type="button" className="btn btn-ghost" onClick={useMyLocation}><Icon name="locate" size={18} /> Moja lokacija</button>
          </div>
          {searchResults?.loading && <p className="muted small">Tražim adresu…</p>}
          {searchResults?.error && <div className="alert alert-warn">{searchResults.error.message}</div>}
          {searchResults?.items && (
            searchResults.items.length === 0 ? <p className="muted small">Adresa nije pronađena. Označite mjesto izravno na karti.</p> : (
              <ul className="search-results">
                {searchResults.items.map((r) => (
                  <li key={`${r.lat}${r.lng}`}><button type="button" className="link-btn" onClick={() => { setPosition({ lat: r.lat, lng: r.lng }); setSearchResults(null) }}><Icon name="pin" size={17} /> {r.label}</button></li>
                ))}
              </ul>
            )
          )}

          <LocationPicker value={position} onChange={setPosition} nearby={nearby} />
          {errors.location && !position && <p className="field-error location-error" role="alert">{errors.location}</p>}

          {position && (
            <div className="geo-result">
              {geo.loading && <p className="muted">Tražim adresu na OpenStreetMapu…</p>}
              {geo.error && (
                <div className="alert alert-warn" role="alert">
                  <Icon name="alert" />
                  <span><strong>Adresu nije moguće automatski odrediti.</strong> {geo.error.message} Upišite je ručno – lokacija na karti je spremljena.</span>
                </div>
              )}
              <Field label="Adresa" name="address" error={errors.address} hint={geo.result ? `Izvor: OpenStreetMap Nominatim · ${geo.result.cached ? 'iz predmemorije, dohvaćeno' : 'dohvaćeno'} ${formatDateTime(geo.result.fetchedAt)}` : 'Možete je i ručno ispraviti.'}>
                <input id="address" value={address} maxLength={255} onChange={(e) => { setAddress(e.target.value); setAddressSource('manual') }} placeholder="Ulica i kućni broj, grad" />
              </Field>
              <p className="muted small">Koordinate: {position.lat.toFixed(5)}, {position.lng.toFixed(5)}</p>
            </div>
          )}

          {nearby.length > 0 && (
            <div className="duplicates" role="region" aria-label="Mogući duplikati">
              <h3><Icon name="alert" /> U blizini već postoje otvorene prijave</h3>
              <p className="muted small">Ako je riječ o istom problemu, podržite postojeću prijavu umjesto nove – tako se brže rješava.</p>
              <ul>
                {nearby.map((n) => (
                  <li key={n.id}>
                    <span><Link to={`/prijave/${n.id}`} target="_blank">{n.title}</Link>
                      <small className="muted"> · {reportNo(n.id)} · {n.distance} m · {STATUS[n.status].label} · {timeAgo(n.createdAt)} · {n.votesCount} glasova</small>
                    </span>
                    {user ? (
                      <button type="button" className="btn btn-sm btn-outline" disabled={voted[n.id]} onClick={() => vote(n.id)}>
                        {voted[n.id] ? <><Icon name="check" size={17} /> Podržano</> : <><Icon name="metoo" size={17} /> I mene muči</>}
                      </button>
                    ) : (
                      <Link to={`/prijave/${n.id}`} target="_blank" className="btn btn-sm btn-outline">Pogledaj stanje</Link>
                    )}
                  </li>
                ))}
              </ul>
            </div>
          )}
          </div>
        </section>

        <section className="card form-part" aria-labelledby="part-2">
          <header className="form-part-head">
            <span className="step-n">2</span>
            <h2 id="part-2">Što je problem?</h2>
            <p>Vrsta problema određuje nadležnu službu – ne morate tražiti kome se obratiti.</p>
          </header>
          <div className="form-part-body">
          <Field label="Kategorija" name="categoryId" error={errors.categoryId} required>
            <div className="cat-grid" role="radiogroup" aria-label="Kategorija">
              {categories.data?.map((c) => (
                <label key={c.id} className={`cat-option ${String(form.categoryId) === String(c.id) ? 'selected' : ''}`} style={{ '--c': c.color }}>
                  <input type="radio" name="categoryId" value={c.id} checked={String(form.categoryId) === String(c.id)} onChange={set('categoryId')} />
                  <span className="cat-icon"><Icon name={categoryIconName(c)} size={26} /></span>
                  <span>{c.name}</span>
                </label>
              ))}
            </div>
          </Field>
          <Field label="Naslov" name="title" error={errors.title} hint="Kratko i jasno, npr. „Rupa na kolniku ispred škole”" required>
            <input id="title" value={form.title} onChange={set('title')} maxLength={150} aria-invalid={!!errors.title} />
          </Field>
          <Field label="Opis" name="description" error={errors.description} hint={`${form.description.length}/2000 – koliko je velik problem, otkad postoji, je li opasan`} required>
            <textarea id="description" rows={5} value={form.description} onChange={set('description')} maxLength={2000} aria-invalid={!!errors.description} />
          </Field>
          {!guest && (
            <label className="check">
              <input type="checkbox" checked={form.isAnonymous} onChange={set('isAnonymous')} />
              Prijavi anonimno <small className="muted">(vaše ime neće biti javno prikazano; službe ga i dalje vide)</small>
            </label>
          )}
          </div>
        </section>

        {guest && (
          <section className="card form-part" aria-labelledby="part-contact">
            <header className="form-part-head">
              <span className="step-n">3</span>
              <h2 id="part-contact">Kako da vam se javimo?</h2>
              <p>Ne trebate račun. Na ovu adresu stižu potvrda s brojem prijave i obavijest o svakoj promjeni statusa.</p>
            </header>
            <div className="form-part-body">
              <Field label="E-pošta" name="reporterEmail" error={errors.reporterEmail} hint="Ne prikazuje se javno; vidi je samo nadležna služba." required>
                <input id="reporterEmail" type="email" autoComplete="email" value={form.reporterEmail} onChange={set('reporterEmail')} maxLength={190} aria-invalid={!!errors.reporterEmail} />
              </Field>
              <Field label="Ime" name="reporterName" error={errors.reporterName} hint="Neobavezno. Ako ga upišete, prikazuje se uz prijavu.">
                <input id="reporterName" autoComplete="given-name" value={form.reporterName} onChange={set('reporterName')} maxLength={80} />
              </Field>
              <p className="muted small">
                Imate račun? <Link to="/prijava" state={{ from: '/prijave/nova' }}>Prijavite se</Link> – tada sve svoje prijave imate na jednom mjestu.
              </p>
            </div>
          </section>
        )}

        <section className="card form-part" aria-labelledby="part-3">
          <header className="form-part-head">
            <span className="step-n">{guest ? 4 : 3}</span>
            <h2 id="part-3">Fotografije</h2>
            <p>Neobavezno, do {MAX_FILES}. Pomažu službi procijeniti problem.</p>
          </header>
          <div className="form-part-body">
          <div
            className="dropzone"
            onDragOver={(e) => e.preventDefault()}
            onDrop={(e) => { e.preventDefault(); addFiles(e.dataTransfer.files) }}
            onClick={() => fileInput.current?.click()}
            role="button"
            tabIndex={0}
            onKeyDown={(e) => (e.key === 'Enter' || e.key === ' ') && fileInput.current?.click()}
          >
            <Icon name="camera" size={28} />
            Povucite fotografije ovdje ili kliknite za odabir
            <small className="muted">JPG, PNG ili WebP, najviše 5 MB po fotografiji</small>
            <input ref={fileInput} type="file" accept={TYPES.join(',')} multiple hidden onChange={(e) => { addFiles(e.target.files); e.target.value = '' }} />
          </div>
          {errors.images && <p className="field-error" role="alert">{errors.images}</p>}
          {files.length > 0 && (
            <div className="thumbs">
              {files.map((f, i) => (
                <div key={f.preview} className="thumb">
                  <img src={f.preview} alt={`Odabrana fotografija ${i + 1}`} />
                  <button type="button" aria-label="Ukloni fotografiju" onClick={() => setFiles((list) => list.filter((_, j) => j !== i))}><Icon name="close" size={16} /></button>
                </div>
              ))}
            </div>
          )}
          </div>
        </section>

        <FormError error={formError} />
        {user && <p className="muted small form-note">Potvrdu s brojem prijave i obavijesti o promjeni statusa šaljemo na {user.email}.</p>}
        <div className="form-actions">
          <Link to="/prijave" className="btn btn-ghost">Odustani</Link>
          <button className="btn btn-primary btn-lg" disabled={busy}>{busy ? 'Šaljem…' : 'Pošalji prijavu'}</button>
        </div>
      </form>
    </div>
  )
}
