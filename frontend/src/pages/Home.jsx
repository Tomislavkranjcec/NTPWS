import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useApi } from '../api/useApi'
import { NewsCard, ReportRows } from '../components/Cards'
import Icon from '../components/Icon'
import { ReportsMap } from '../components/Maps'
import Receipt from '../components/Receipt'
import { EmptyState, ErrorState, Spinner } from '../components/ui'
import { formatDuration } from '../utils/format'

export default function Home() {
  const stats = useApi('/statistika')
  const reports = useApi('/prijave?perPage=6&sort=newest')
  const points = useApi('/prijave/karta?status=otvorene')
  const news = useApi('/vijesti?perPage=3')
  const leaders = useApi('/ljestvica')
  // potvrda na naslovnici: prijava koja je upravo u obradi (s poviješću žigova)
  const inProgress = useApi('/prijave?status=u_tijeku&perPage=1&sort=updated')
  const featuredId = inProgress.data?.[0]?.id ?? (inProgress.data && reports.data?.[0]?.id)
  const featured = useApi(featuredId ? `/prijave/${featuredId}` : null)
  const [hotId, setHotId] = useState(null)
  const [lookup, setLookup] = useState('')
  const navigate = useNavigate()

  const s = stats.data
  return (
    <>
      <section className="hero">
        <div className="container hero-inner">
          <div className="hero-text">
            <h1>Vidiš problem u kvartu? <span className="accent">Prijavi ga u 30 sekundi.</span></h1>
            <p className="lead">
              Rupa na cesti, ugašena rasvjeta ili divlji otpad – označi mjesto na karti, dodaj fotografiju
              i prati kako nadležne službe rješavaju problem, korak po korak.
            </p>
            <div className="hero-actions">
              <Link to="/prijave/nova" className="btn btn-primary btn-lg"><Icon name="pin" /> Prijavi problem</Link>
              <Link to="/karta" className="btn btn-outline btn-lg"><Icon name="map" /> Pogledaj kartu</Link>
            </div>
            <form className="status-lookup" role="search" onSubmit={(e) => { e.preventDefault(); const n = parseInt(lookup, 10); if (n > 0) navigate(`/prijave/${n}`) }}>
              <label htmlFor="lookup">Imate broj prijave?</label>
              <input id="lookup" inputMode="numeric" pattern="[0-9]*" placeholder="npr. 0014" value={lookup} onChange={(e) => setLookup(e.target.value.replace(/\D/g, '').slice(0, 7))} />
              <button className="btn btn-outline btn-sm" disabled={!lookup}>Provjeri stanje</button>
            </form>
            {s && (
              <p className="hero-ledger" aria-label="Statistika">
                <span><b>{s.open}</b>trenutno otvorenih</span>
                <span><b>{s.byStatus.rijesena}</b>riješenih problema</span>
                <span><b>{s.total}</b>ukupno prijava</span>
                <span>prosječno rješavanje <b>{formatDuration(s.avgResolutionHours)}</b></span>
              </p>
            )}
          </div>
          <div className="hero-receipt">
            {featured.data
              ? <Receipt report={featured.data} link animateLatest />
              : <div className="receipt receipt-skeleton" aria-hidden="true" />}
          </div>
        </div>
      </section>

      <section className="container section home-board">
        <div>
          <div className="section-head">
            <h2>Najnovije prijave</h2>
            <Link to="/prijave" className="go">Sve prijave <Icon name="arrowRight" size={18} /></Link>
          </div>
          {reports.loading && <Spinner />}
          {reports.error && <ErrorState error={reports.error} onRetry={reports.reload} />}
          {reports.data && (reports.data.length === 0
            ? <EmptyState icon="inbox" title="Još nema prijava">Budite prvi koji će prijaviti problem u svom kvartu.</EmptyState>
            : <ReportRows reports={reports.data} onHover={setHotId} />)}
        </div>
        <div className="home-map">
          <div className="section-head">
            <h2>Otvoreni problemi na karti</h2>
            <Link to="/karta" className="go">Cijela karta <Icon name="arrowRight" size={18} /></Link>
          </div>
          {points.error ? <ErrorState error={points.error} onRetry={points.reload} /> : <ReportsMap points={points.data ?? []} height={460} hotId={hotId} />}
        </div>
      </section>

      <section className="container steps-wrap" aria-label="Kako ide prijava">
        <div className="steps">
          <div className="step"><span className="step-n">1</span><h3>Označi lokaciju</h3><p>Klikni na kartu – adresu ćemo pronaći automatski preko OpenStreetMapa.</p></div>
          <div className="step"><span className="step-n">2</span><h3>Opiši i fotografiraj</h3><p>Odaberi kategoriju i priloži fotografije. Upozorit ćemo te ako je problem već prijavljen.</p></div>
          <div className="step"><span className="step-n">3</span><h3>Prati rješavanje</h3><p>Dobivaj obavijesti o svakoj promjeni statusa i službenim odgovorima referenata.</p></div>
        </div>
      </section>

      <section className="container section two-col">
        <div>
          <div className="section-head">
            <h2>Vijesti i obavijesti</h2>
            <Link to="/vijesti" className="go">Sve vijesti <Icon name="arrowRight" size={18} /></Link>
          </div>
          {news.loading && <Spinner />}
          {news.error && <ErrorState error={news.error} onRetry={news.reload} />}
          {news.data && (news.data.length === 0
            ? <EmptyState icon="news" title="Nema objavljenih vijesti" />
            : <div className="grid grid-news news-stack">{news.data.map((n, i) => <NewsCard key={n.id} news={n} large={i === 0} />)}</div>)}
        </div>
        <aside className="card leaderboard">
          <h2>Najaktivniji građani</h2>
          <p className="muted small">Bodovi: 10 za prijavu, 20 kad je vaš problem riješen.</p>
          {leaders.data?.length ? (
            <ol>
              {leaders.data.map((l) => (
                <li key={l.id}>
                  <span className="lb-name">{l.name}<small className="muted">{l.badge.name}{l.neighborhood ? ` · ${l.neighborhood}` : ''}</small></span>
                  <strong>{l.points}</strong>
                </li>
              ))}
            </ol>
          ) : <p className="muted">Ljestvica je još prazna.</p>}
        </aside>
      </section>
    </>
  )
}
