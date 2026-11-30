import { Link } from 'react-router-dom'
import { formatDate, reportNo, timeAgo } from '../utils/format'
import { useReportTransition } from '../utils/reportTransition'
import Icon, { categoryIconName } from './Icon'
import { MiniStamps } from './Stamps'
import { StatusBadge } from './ui'

/** Redak popisa prijava – odrezak potvrde: broj, naslov, kategorija, adresa, žigovi. */
export function ReportRow({ report, onHover }) {
  const go = useReportTransition()
  const address = report.location.address ?? `${report.location.lat.toFixed(4)}, ${report.location.lng.toFixed(4)}`
  return (
    <li
      className="row"
      onMouseEnter={onHover && (() => onHover(report.id))}
      onMouseLeave={onHover && (() => onHover(null))}
      onFocus={onHover && (() => onHover(report.id))}
      onBlur={onHover && (() => onHover(null))}
    >
      <span className="row-no" aria-hidden="true">{reportNo(report.id)}</span>
      <span className="row-thumb" style={{ '--c': report.category.color }} aria-hidden="true">
        {report.thumbnail ? <img src={report.thumbnail} alt="" loading="lazy" /> : <Icon name={categoryIconName(report.category.slug)} size={26} />}
      </span>
      <div>
        <h3 className="row-title">
          <Link to={`/prijave/${report.id}`} onClick={(e) => go(e, `/prijave/${report.id}`)}><span className="sr-only">Prijava {reportNo(report.id)}: </span>{report.title}</Link>
        </h3>
        <p className="row-sub">
          <span>{report.category.name}</span>
          <span className="only-narrow">{address}</span>
        </p>
      </div>
      <span className="row-addr" title={address}>{address}</span>
      <span className="row-status">
        <MiniStamps status={report.status} />
        <StatusBadge status={report.status} />
      </span>
      <span className="row-meta">
        <span title="Broj građana koje muči isti problem"><Icon name="metoo" size={16} /> {report.votesCount}<span className="sr-only"> glasova</span></span>
        <span title="Komentari"><Icon name="comment" size={16} /> {report.commentsCount}<span className="sr-only"> komentara</span></span>
        <span>{timeAgo(report.createdAt)}</span>
      </span>
    </li>
  )
}

export function ReportRows({ reports, onHover }) {
  return <ul className="rows">{reports.map((r) => <ReportRow key={r.id} report={r} onHover={onHover} />)}</ul>
}

/** Zadržano zbog kompatibilnosti: kartica = jedan redak. */
export function ReportCard({ report }) {
  return <ul className="rows"><ReportRow report={report} /></ul>
}

export function NewsCard({ news, large }) {
  return (
    <article className={`news-card ${large ? 'news-card-large' : ''} ${news.image ? '' : 'is-textonly'}`}>
      <Link to={`/vijesti/${news.slug}`} className="card-link" aria-label={news.title} />
      {news.image && <div className="news-image"><img src={news.image.url} alt="" loading="lazy" /></div>}
      <div className="card-body">
        <h3 className="card-title">{news.title}</h3>
        <p className="muted line-clamp-3">{news.summary}</p>
        <p className="muted small news-meta">
          {news.isFeatured && <span className="chip chip-accent"><Icon name="star" size={15} /> Istaknuto</span>}
          <span>{news.category.name} · {formatDate(news.publishedAt)} · {news.author.name} · {news.readingMinutes} min čitanja</span>
        </p>
      </div>
    </article>
  )
}
