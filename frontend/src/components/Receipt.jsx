import { Link } from 'react-router-dom'
import { formatDate, PRIORITY, reportNo, STATUS } from '../utils/format'
import Icon, { categoryIconName } from './Icon'
import { StampStrip } from './Stamps'
import { useReportTransition } from '../utils/reportTransition'

/**
 * Potvrda prijave: odrezak s brojem i datumom, tijelo s naslovom, adresom,
 * poljima obrasca i nizom datumskih žigova. Jedini izdignuti objekt na stranici.
 */
export default function Receipt({ report: r, link = false, headingLevel = 2, showPriority = false, animateLatest = false, className = '', children }) {
  const H = `h${headingLevel}`
  const go = useReportTransition()
  const title = link ? <Link to={`/prijave/${r.id}`} onClick={(e) => go(e, `/prijave/${r.id}`)}>{r.title}</Link> : r.title
  return (
    <article className={`receipt ${className}`}>
      <div className="receipt-stub">
        <div>
          <div className="label">Prijava br.</div>
          <div className="receipt-no">{reportNo(r.id)}</div>
        </div>
        <div className="label">{formatDate(r.createdAt)}</div>
      </div>
      <div className="receipt-body">
        <H className="receipt-title">{title}</H>
        <p className="byline">
          <span><Icon name="pin" size={17} /> {r.location?.address ?? 'Adresa nije navedena'}</span>
        </p>
        {children}
        <dl className="receipt-fields">
          <div>
            <dt>Kategorija</dt>
            <dd className="chip" style={{ '--c': r.category.color }}><Icon name={categoryIconName(r.category)} size={18} /> {r.category.name}</dd>
          </div>
          <div><dt>Nadležna služba</dt><dd>{r.category.department || '—'}</dd></div>
          {showPriority && (
            <div><dt>Prioritet</dt><dd style={{ color: PRIORITY[r.priority]?.color }}>{PRIORITY[r.priority]?.label ?? r.priority}</dd></div>
          )}
          {!showPriority && <div className="sr-only"><dt>Status</dt><dd>{STATUS[r.status]?.label}</dd></div>}
        </dl>
        <StampStrip status={r.status} history={r.history ?? []} createdAt={r.createdAt} resolvedAt={r.resolvedAt} animateLatest={animateLatest} />
      </div>
    </article>
  )
}
