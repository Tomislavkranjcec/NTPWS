import { Link } from 'react-router-dom'
import { formatDate, timeAgo } from '../utils/format'
import { CategoryChip, StatusBadge } from './ui'

export function ReportCard({ report }) {
  return (
    <article className="card report-card">
      <Link to={`/prijave/${report.id}`} className="card-link" aria-label={report.title} />
      <div className="report-thumb" style={{ '--c': report.category.color }}>
        {report.thumbnail ? <img src={report.thumbnail} alt="" loading="lazy" /> : <span aria-hidden="true">{report.category.icon}</span>}
        <StatusBadge status={report.status} />
      </div>
      <div className="card-body">
        <CategoryChip category={report.category} />
        <h3 className="card-title">{report.title}</h3>
        <p className="muted small line-clamp">📍 {report.location.address ?? `${report.location.lat.toFixed(4)}, ${report.location.lng.toFixed(4)}`}</p>
        <div className="card-foot">
          <span title="Broj građana koje muči isti problem">👍 {report.votesCount}</span>
          <span title="Komentari">💬 {report.commentsCount}</span>
          <span className="muted small">{timeAgo(report.createdAt)}</span>
        </div>
      </div>
    </article>
  )
}

export function NewsCard({ news, large }) {
  return (
    <article className={`card news-card ${large ? 'news-card-large' : ''}`}>
      <Link to={`/vijesti/${news.slug}`} className="card-link" aria-label={news.title} />
      <div className="news-image">
        {news.image ? <img src={news.image.url} alt="" loading="lazy" /> : <div className="news-image-placeholder" aria-hidden="true">📰</div>}
      </div>
      <div className="card-body">
        <div className="news-meta">
          <span className="chip chip-plain">{news.category.name}</span>
          {news.isFeatured && <span className="chip chip-accent">★ Istaknuto</span>}
        </div>
        <h3 className="card-title">{news.title}</h3>
        <p className="muted line-clamp-3">{news.summary}</p>
        <p className="muted small">
          {formatDate(news.publishedAt)} · {news.author.name} · {news.readingMinutes} min čitanja
        </p>
      </div>
    </article>
  )
}
