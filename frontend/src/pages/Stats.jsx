import { useApi } from '../api/useApi'
import Icon, { categoryIconName } from '../components/Icon'
import { ErrorState, Spinner } from '../components/ui'
import { formatDuration, STATUS } from '../utils/format'

const MONTHS = ['sij', 'velj', 'ožu', 'tra', 'svi', 'lip', 'srp', 'kol', 'ruj', 'lis', 'stu', 'pro']

function MonthlyChart({ data }) {
  const max = Math.max(1, ...data.map((d) => d.created))
  return (
    <div className="col-chart" role="img" aria-label="Broj prijava po mjesecima">
      {data.map((d) => (
        <div key={d.month} className="col">
          <div className="col-bars">
            <div className="col-bar created" style={{ height: `${(d.created / max) * 100}%` }} title={`Prijavljeno: ${d.created}`}><span>{d.created}</span></div>
            <div className="col-bar resolved" style={{ height: `${(d.resolved / max) * 100}%` }} title={`Riješeno: ${d.resolved}`} />
          </div>
          <small>{MONTHS[Number(d.month.slice(5)) - 1]}</small>
        </div>
      ))}
    </div>
  )
}

export default function Stats() {
  const { data: s, loading, error, reload } = useApi('/statistika')
  const leaders = useApi('/ljestvica')

  if (loading) return <Spinner />
  if (error) return <div className="container section"><ErrorState error={error} onRetry={reload} /></div>

  const maxCat = Math.max(1, ...s.byCategory.map((c) => c.total))
  const resolvedPct = s.total ? Math.round((s.byStatus.rijesena / s.total) * 100) : 0

  return (
    <div className="container section">
      <header className="page-head">
        <h1>Statistika i transparentnost</h1>
        <p className="muted">Javni podaci o prijavama i brzini rješavanja – izračunati iz baze u stvarnom vremenu.</p>
      </header>

      <div className="kpis">
        <div className="kpi"><span>Ukupno prijava</span><strong>{s.total}</strong></div>
        <div className="kpi"><span>Riješeno</span><strong>{resolvedPct} %</strong><small className="muted">{s.byStatus.rijesena} prijava</small></div>
        <div className="kpi"><span>Prosječno vrijeme rješavanja</span><strong>{formatDuration(s.avgResolutionHours)}</strong></div>
        <div className="kpi"><span>Zadnjih 30 dana</span><strong>+{s.last30Days.created}</strong><small className="muted">{s.last30Days.resolved} riješeno</small></div>
        <div className="kpi"><span>Aktivnih građana</span><strong>{s.activeCitizens}</strong></div>
      </div>

      <div className="two-col section">
        <section className="card pad">
          <h2>Po statusu</h2>
          <div className="stacked" role="img" aria-label="Udio prijava po statusu">
            {Object.entries(s.byStatus).map(([k, v]) => v > 0 && (
              <div key={k} style={{ flex: v, background: STATUS[k].color }} title={`${STATUS[k].label}: ${v}`} />
            ))}
          </div>
          <ul className="legend-list">
            {Object.entries(s.byStatus).map(([k, v]) => (
              <li key={k}><span className="dot" style={{ background: STATUS[k].color }} /> {STATUS[k].label} <strong>{v}</strong></li>
            ))}
          </ul>

          <h2 className="mt">Po mjesecima</h2>
          {s.monthly.length ? <MonthlyChart data={s.monthly} /> : <p className="muted">Nema podataka.</p>}
          <p className="small muted"><span className="dot" style={{ background: 'var(--ink)' }} /> prijavljeno &nbsp; <span className="dot" style={{ background: 'var(--green)' }} /> riješeno</p>
        </section>

        <section className="card pad">
          <h2>Po kategorijama</h2>
          <table className="bar-table">
            <thead><tr><th>Kategorija</th><th>Prijava</th><th>Prosj. rješavanje</th></tr></thead>
            <tbody>
              {s.byCategory.map((c) => (
                <tr key={c.id}>
                  <td><span style={{ '--c': c.color }} className="chip"><Icon name={categoryIconName(c)} size={18} /> {c.name}</span></td>
                  <td>
                    <div className="hbar"><div style={{ width: `${(c.total / maxCat) * 100}%`, background: c.color }} /><span>{c.total}</span></div>
                    <small className="muted">{c.open} otvoreno · {c.resolved} riješeno</small>
                  </td>
                  <td>{formatDuration(c.avgResolutionHours)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      </div>

      <div className="two-col">
        <section className="card pad">
          <h2>Najčešća područja</h2>
          {s.topAreas.length ? (
            <ol className="rank">{s.topAreas.map((a) => <li key={a.area}><span>{a.area}</span><strong>{a.total}</strong></li>)}</ol>
          ) : <p className="muted">Nema podataka.</p>}
        </section>
        <section className="card pad">
          <h2>Ljestvica građana</h2>
          {leaders.data?.length ? (
            <ol className="rank">{leaders.data.map((l) => <li key={l.id}><span>{l.name} <small className="muted">· {l.badge.name}</small></span><strong>{l.points}</strong></li>)}</ol>
          ) : <p className="muted">Još nema bodova.</p>}
        </section>
      </div>
    </div>
  )
}
