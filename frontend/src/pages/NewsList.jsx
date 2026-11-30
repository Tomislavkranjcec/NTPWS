import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { qs } from '../api/client'
import { useApi } from '../api/useApi'
import { NewsCard } from '../components/Cards'
import { EmptyState, ErrorState, Pagination, Spinner } from '../components/ui'

export default function NewsList() {
  const [params, setParams] = useSearchParams()
  const q = params.get('q') ?? ''
  const category = params.get('kategorija') ?? ''
  const page = Number(params.get('page') ?? 1)
  const [search, setSearch] = useState(q)
  useEffect(() => setSearch(q), [q])

  const categories = useApi('/kategorije')
  const news = useApi('/vijesti' + qs({ q, kategorija: category, page, perPage: 9 }))

  const update = (changes) => {
    const next = new URLSearchParams(params)
    Object.entries(changes).forEach(([k, v]) => (v ? next.set(k, v) : next.delete(k)))
    if (!('page' in changes)) next.delete('page')
    setParams(next)
  }

  return (
    <div className="container section">
      <header className="page-head">
        <h1>Vijesti i obavijesti</h1>
        <p className="muted">Radovi, akcije i službene obavijesti grada.</p>
      </header>

      <form className="toolbar" role="search" onSubmit={(e) => { e.preventDefault(); update({ q: search.trim() }) }}>
        <label htmlFor="news-q" className="sr-only">Pretraži vijesti</label>
        <input id="news-q" type="search" placeholder="Pretraži po naslovu ili sadržaju…" value={search} onChange={(e) => setSearch(e.target.value)} maxLength={100} />
        <button className="btn btn-primary">Traži</button>
      </form>

      <div className="chips" role="group" aria-label="Filtriranje po kategoriji">
        <button className={`chip-btn ${!category ? 'active' : ''}`} onClick={() => update({ kategorija: '' })}>Sve</button>
        {categories.data?.filter((c) => c.newsCount > 0).map((c) => (
          <button key={c.id} className={`chip-btn ${category === c.slug ? 'active' : ''}`} onClick={() => update({ kategorija: c.slug })}>
            {c.name} <span className="muted">({c.newsCount})</span>
          </button>
        ))}
      </div>

      {news.loading && <Spinner />}
      {news.error && <ErrorState error={news.error} onRetry={news.reload} />}
      {news.data && news.data.length === 0 && (
        <EmptyState icon="search" title="Nema rezultata" action={(q || category) && <button className="btn btn-outline" onClick={() => setParams({})}>Očisti filtre</button>}>
          {q ? <>Nema vijesti koje sadrže „{q}”.</> : 'U ovoj kategoriji još nema objavljenih vijesti.'}
        </EmptyState>
      )}
      {news.data && news.data.length > 0 && (
        <>
          {q && <p className="muted">Pronađeno {news.meta.total} rezultata za „{q}”.</p>}
          <div className="grid grid-3">{news.data.map((n) => <NewsCard key={n.id} news={n} />)}</div>
          <Pagination meta={news.meta} onPage={(p) => update({ page: String(p) })} />
        </>
      )}
    </div>
  )
}
