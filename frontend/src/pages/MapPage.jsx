import { useState } from 'react'
import { qs } from '../api/client'
import { useApi } from '../api/useApi'
import Icon, { categoryIconName } from '../components/Icon'
import { ReportsMap } from '../components/Maps'
import { ErrorState, Spinner } from '../components/ui'
import { STATUS } from '../utils/format'

export default function MapPage() {
  const [status, setStatus] = useState('otvorene')
  const [category, setCategory] = useState('')
  const categories = useApi('/kategorije-prijava')
  const points = useApi('/prijave/karta' + qs({ status, kategorija: category }))

  return (
    <div className="map-page">
      <div className="map-sidebar card">
        <h1>Karta problema</h1>
        <p className="muted small">Svaka oznaka je jedna prijava. Boja i ikona označavaju kategoriju.</p>
        <label>Status
          <select value={status} onChange={(e) => setStatus(e.target.value)}>
            <option value="">Sve prijave</option>
            <option value="otvorene">Samo otvorene</option>
            {Object.entries(STATUS).map(([k, s]) => <option key={k} value={k}>{s.label}</option>)}
          </select>
        </label>
        <div className="legend" role="group" aria-label="Kategorije">
          <button className={`legend-item ${!category ? 'active' : ''}`} onClick={() => setCategory('')}>Sve kategorije</button>
          {categories.data?.map((c) => (
            <button key={c.id} className={`legend-item ${category === c.slug ? 'active' : ''}`} onClick={() => setCategory(c.slug)} style={{ '--c': c.color }}>
              <span className="legend-dot"><Icon name={categoryIconName(c)} size={22} /></span> {c.name} <span className="muted">{c.openCount}</span>
            </button>
          ))}
        </div>
        {points.data && <p className="muted small">Prikazano: <strong>{points.data.length}</strong></p>}
      </div>
      <div className="map-main">
        {points.loading && !points.data && <Spinner />}
        {points.error ? <ErrorState error={points.error} onRetry={points.reload} /> : <ReportsMap points={points.data ?? []} height="calc(100vh - 140px)" />}
      </div>
    </div>
  )
}
