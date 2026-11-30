import { STAMP_ORDER, STATUS, stampDate } from '../utils/format'

/** Jedan okrugli datumski žig. `fresh` ga jednom utisne (potpisni pokret). */
export function Stamp({ status, date, empty, fresh, tilt = 0, size = 'md' }) {
  const s = STATUS[status]
  const rejected = status === 'odbijena'
  return (
    <span
      className={`stamp stamp-${size} ${empty ? 'is-empty' : ''} ${rejected ? 'is-rejected' : ''} ${fresh ? 'is-fresh' : ''}`}
      style={{ '--tilt': `${tilt}deg` }}
      aria-hidden="true"
    >
      <span className="stamp-word">{s?.stamp ?? status}</span>
      <span className="stamp-date">{empty ? '—' : date}</span>
    </span>
  )
}

// blagi, ali stalni nagib – kao da je žig udaren rukom
const TILTS = [-7, 4, -3, 6, -5]

/**
 * Niz žigova prijave. Za svaki dosegnuti status žig s datumom (iz povijesti),
 * za sljedeće korake prazan isprekidani prsten. Odbijena prijava završava crvenim žigom.
 */
export function StampStrip({ status, history = [], createdAt, resolvedAt, size = 'md', animateLatest = false }) {
  const reachedAt = {}
  for (const h of history) if (!reachedAt[h.newStatus]) reachedAt[h.newStatus] = h.createdAt
  if (!reachedAt.nova && createdAt) reachedAt.nova = createdAt
  if (!reachedAt.rijesena && resolvedAt) reachedAt.rijesena = resolvedAt

  const rejected = status === 'odbijena'
  const currentIdx = rejected
    ? Math.max(0, ...STAMP_ORDER.map((k, i) => (reachedAt[k] ? i : 0)))
    : STAMP_ORDER.indexOf(status)
  const steps = rejected ? [...STAMP_ORDER.slice(0, currentIdx + 1), 'odbijena'] : STAMP_ORDER
  const latest = rejected ? steps.length - 1 : currentIdx

  return (
    <ol className={`stamp-strip stamp-strip-${size}`} aria-label="Tijek prijave">
      {steps.map((k, i) => {
        const reached = rejected || i <= currentIdx
        return (
          <li key={k} aria-current={i === latest ? 'step' : undefined}>
            <Stamp
              status={k}
              size={size}
              empty={!reached}
              date={stampDate(k === 'odbijena' ? history.at(-1)?.createdAt : reachedAt[k])}
              tilt={reached ? TILTS[i % TILTS.length] : 0}
              fresh={animateLatest && i === latest}
            />
            <span className="sr-only">{reached ? `${STATUS[k].label}${reachedAt[k] ? `, ${stampDate(reachedAt[k])}` : ''}` : `${STATUS[k].label} – još nije`}</span>
          </li>
        )
      })}
    </ol>
  )
}

/** Mali niz prstenova istog razmjera za retke popisa i oznake karte. */
export function MiniStamps({ status }) {
  const rejected = status === 'odbijena'
  const idx = rejected ? 0 : STAMP_ORDER.indexOf(status)
  return (
    <span className={`mini-stamps ${rejected ? 'is-rejected' : ''}`} role="img" aria-label={`Status: ${STATUS[status]?.label ?? status}`}>
      {STAMP_ORDER.map((k, i) => (
        <i key={k} className={rejected ? (i === 0 ? 'on' : i === 1 ? 'x' : '') : i <= idx ? 'on' : ''} />
      ))}
    </span>
  )
}
