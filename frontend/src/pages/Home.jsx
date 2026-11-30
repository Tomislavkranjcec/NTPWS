import { Link } from 'react-router-dom'
import { useApi } from '../api/useApi'
import { NewsCard, ReportCard } from '../components/Cards'
import { ReportsMap } from '../components/Maps'
import { EmptyState, ErrorState, Spinner } from '../components/ui'
import { formatDuration } from '../utils/format'

export default function Home() {
  const stats = useApi('/statistika')
  const reports = useApi('/prijave?perPage=6&sort=newest')
  const points = useApi('/prijave/karta?status=otvorene')
  const news = useApi('/vijesti?perPage=3')
  const leaders = useApi('/ljestvica')

  const s = stats.data
  return (
    <>
      <section className="hero">
        <div className="container hero-inner">
          <div className="hero-text">
            <span className="eyebrow">Gradska platforma za komunalne prijave</span>
            <h1>Vidiš problem u kvartu? <span className="accent">Prijavi ga u 30 sekundi.</span></h1>
            <p className="lead">
              Rupa na cesti, ugašena rasvjeta ili divlji otpad – označi mjesto na karti, dodaj fotografiju
              i prati kako nadležne službe rješavaju problem, korak po korak.
            </p>
            <div className="hero-actions">
              <Link to="/prijave/nova" className="btn btn-primary btn-lg">📍 Prijavi problem</Link>
              <Link to="/karta" className="btn btn-outline btn-lg">🗺️ Pogledaj kartu</Link>
            </div>
          </div>
          <div className="hero-stats" aria-label="Statistika">
            {stats.loading && <Spinner />}
            {s && (
              <>
                <div className="stat-tile"><strong>{s.total}</strong><span>ukupno prijava</span></div>
                <div className="stat-tile ok"><strong>{s.byStatus.rijesena}</strong><span>riješenih problema</span></div>
                <div className="stat-tile warn"><strong>{s.open}</strong><span>trenutno otvorenih</span></div>
                <div className="stat-tile"><strong>{formatDuration(s.avgResolutionHours)}</strong><span>prosječno rješavanje</span></div>
              </>
            )}
          </div>
        </div>
      </section>

      <section className="container section">
        <div className="steps">
          <div className="step"><span className="step-n">1</span><h3>Označi lokaciju</h3><p className="muted">Klikni na kartu – adresu ćemo pronaći automatski preko OpenStreetMapa.</p></div>
          <div className="step"><span className="step-n">2</span><h3>Opiši i fotografiraj</h3><p className="muted">Odaberi kategoriju i priloži fotografije. Upozorit ćemo te ako je problem već prijavljen.</p></div>
          <div className="step"><span className="step-n">3</span><h3>Prati rješavanje</h3><p className="muted">Dobivaj obavijesti o svakoj promjeni statusa i službenim odgovorima referenata.</p></div>
        </div>
      </section>

      <section className="container section">
        <div className="section-head">
          <h2>Otvoreni problemi na karti</h2>
          <Link to="/karta">Cijela karta →</Link>
        </div>
        {points.error ? <ErrorState error={points.error} onRetry={points.reload} /> : <ReportsMap points={points.data ?? []} height={380} />}
      </section>

      <section className="container section">
        <div className="section-head">
          <h2>Najnovije prijave</h2>
          <Link to="/prijave">Sve prijave →</Link>
        </div>
        {reports.loading && <Spinner />}
        {reports.error && <ErrorState error={reports.error} onRetry={reports.reload} />}
        {reports.data && (reports.data.length === 0
          ? <EmptyState icon="🌤️" title="Još nema prijava">Budite prvi koji će prijaviti problem u svom kvartu.</EmptyState>
          : <div className="grid grid-3">{reports.data.map((r) => <ReportCard key={r.id} report={r} />)}</div>)}
      </section>

      <section className="container section two-col">
        <div>
          <div className="section-head">
            <h2>Vijesti i obavijesti</h2>
            <Link to="/vijesti">Sve vijesti →</Link>
          </div>
          {news.loading && <Spinner />}
          {news.error && <ErrorState error={news.error} onRetry={news.reload} />}
          {news.data && (news.data.length === 0
            ? <EmptyState icon="📰" title="Nema objavljenih vijesti" />
            : <div className="grid grid-news">{news.data.map((n, i) => <NewsCard key={n.id} news={n} large={i === 0} />)}</div>)}
        </div>
        <aside className="card leaderboard">
          <h2>🏆 Najaktivniji građani</h2>
          <p className="muted small">Bodovi: 10 za prijavu, 20 kad je vaš problem riješen.</p>
          {leaders.data?.length ? (
            <ol>
              {leaders.data.map((l) => (
                <li key={l.id}>
                  <span className="lb-badge" title={l.badge.name}>{l.badge.icon}</span>
                  <span className="lb-name">{l.name}<small className="muted">{l.neighborhood}</small></span>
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
