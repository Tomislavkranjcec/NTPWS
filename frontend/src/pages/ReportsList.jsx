import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { qs } from '../api/client'
import { useApi } from '../api/useApi'
import { ReportRows } from '../components/Cards'
import Icon from '../components/Icon'
import { ReportsMap } from '../components/Maps'
import { EmptyState, ErrorState, Pagination, Spinner } from '../components/ui'
import { useAuth } from '../context/AuthContext'
import { STATUS } from '../utils/format'

export default function ReportsList() {
  const { user } = useAuth()
  const [params, setParams] = useSearchParams()
  const get = (k, d = '') => params.get(k) ?? d
  const view = get('prikaz', 'popis')
  const filters = { q: get('q'), status: get('status'), kategorija: get('kategorija'), sort: get('sort', 'newest'), moje: get('moje') }
  const page = Number(get('page', 1))
  const [search, setSearch] = useState(filters.q)
  useEffect(() => setSearch(filters.q), [filters.q])

  const categories = useApi('/kategorije-prijava')
  const list = useApi('/prijave' + qs({ ...filters, page, perPage: 12 }), { enabled: view === 'popis' })
  const map = useApi('/prijave/karta' + qs({ ...filters, sort: undefined }), { enabled: view === 'karta' })

  const update = (changes) => {
    const next = new URLSearchParams(params)
    Object.entries(changes).forEach(([k, v]) => (v ? next.set(k, v) : next.delete(k)))
    if (!('page' in changes)) next.delete('page')
    setParams(next)
  }
  const active = filters.q || filters.status || filters.kategorija || filters.moje
  const current = view === 'popis' ? list : map

  return (
    <div className="container section">
      <header className="page-head row-between">
        <div>
          <h1>Prijave problema</h1>
          <p className="muted">Pregledaj što su građani prijavili i kako se problemi rješavaju.</p>
        </div>
        <Link to="/prijave/nova" className="btn btn-primary"><Icon name="plus" size={18} /> Nova prijava</Link>
      </header>

      <div className="filters card">
        <form className="filter-search" role="search" onSubmit={(e) => { e.preventDefault(); update({ q: search.trim() }) }}>
          <label htmlFor="rq" className="sr-only">Pretraži prijave</label>
          <input id="rq" type="search" placeholder="Pretraži naslov, opis ili adresu…" value={search} onChange={(e) => setSearch(e.target.value)} maxLength={100} />
          <button className="btn btn-primary"><Icon name="search" size={18} /> Traži</button>
        </form>
        <div className="filter-row">
          <label>Status
            <select value={filters.status} onChange={(e) => update({ status: e.target.value })}>
              <option value="">Svi</option>
              <option value="otvorene">Otvorene</option>
              {Object.entries(STATUS).map(([k, s]) => <option key={k} value={k}>{s.label}</option>)}
            </select>
          </label>
          <label>Kategorija
            <select value={filters.kategorija} onChange={(e) => update({ kategorija: e.target.value })}>
              <option value="">Sve</option>
              {categories.data?.map((c) => <option key={c.id} value={c.slug}>{c.name}</option>)}
            </select>
          </label>
          {view === 'popis' && (
            <label>Poredak
              <select value={filters.sort} onChange={(e) => update({ sort: e.target.value })}>
                <option value="newest">Najnovije</option>
                <option value="oldest">Najstarije</option>
                <option value="votes">Najviše glasova</option>
                <option value="updated">Nedavno ažurirane</option>
              </select>
            </label>
          )}
          {user && (
            <label className="check">
              <input type="checkbox" checked={filters.moje === '1'} onChange={(e) => update({ moje: e.target.checked ? '1' : '' })} /> Samo moje
            </label>
          )}
          <div className="segmented" role="tablist" aria-label="Prikaz">
            <button role="tab" aria-selected={view === 'popis'} className={view === 'popis' ? 'active' : ''} onClick={() => update({ prikaz: '' })}><Icon name="list" size={18} /> Popis</button>
            <button role="tab" aria-selected={view === 'karta'} className={view === 'karta' ? 'active' : ''} onClick={() => update({ prikaz: 'karta' })}><Icon name="map" size={18} /> Karta</button>
          </div>
        </div>
      </div>

      {current.loading && <Spinner />}
      {current.error && <ErrorState error={current.error} onRetry={current.reload} />}

      {view === 'karta' && map.data && (
        <>
          <p className="muted small">Prikazano {map.data.length} prijava.</p>
          <ReportsMap points={map.data} height={560} />
        </>
      )}

      {view === 'popis' && list.data && (list.data.length === 0 ? (
        <EmptyState icon="search" title="Nema prijava za odabrane filtre" action={active && <button className="btn btn-outline" onClick={() => setParams({})}>Očisti filtre</button>}>
          {filters.q ? <>Pojam „{filters.q}” nije pronađen. Pokušajte s drugim pojmom.</> : 'Promijenite filtre ili prijavite novi problem.'}
        </EmptyState>
      ) : (
        <>
          <div className="section-head"><h2 className="sr-only">Rezultati</h2><p className="meta">Pronađeno <b className="num">{list.meta.total}</b> prijava</p></div>
          <ReportRows reports={list.data} />
          <Pagination meta={list.meta} onPage={(p) => update({ page: String(p) })} />
        </>
      ))}
    </div>
  )
}
