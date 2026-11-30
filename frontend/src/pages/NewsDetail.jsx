import { Link, useParams } from 'react-router-dom'
import { useApi } from '../api/useApi'
import { NewsCard } from '../components/Cards'
import { ErrorState, Spinner } from '../components/ui'
import { formatDate } from '../utils/format'

export default function NewsDetail() {
  const { slug } = useParams()
  const { data: news, loading, error, reload } = useApi(`/vijesti/${encodeURIComponent(slug)}`)

  if (loading) return <Spinner />
  if (error) return <div className="container section"><ErrorState error={error} onRetry={error.status !== 404 ? reload : undefined} /><p className="center"><Link to="/vijesti">← Natrag na vijesti</Link></p></div>

  return (
    <article className="container section article">
      <nav className="breadcrumbs" aria-label="Putanja"><Link to="/vijesti">Vijesti</Link> › <Link to={`/vijesti?kategorija=${news.category.slug}`}>{news.category.name}</Link></nav>
      <header>
        <span className="chip chip-plain">{news.category.name}</span>
        <h1>{news.title}</h1>
        <p className="lead">{news.summary}</p>
        <p className="muted small">
          ✍️ {news.author.name} · 📅 {formatDate(news.publishedAt)} · ⏱️ {news.readingMinutes} min čitanja
        </p>
      </header>
      {news.image && <img className="article-image" src={news.image.url} alt="" width={news.image.width} height={news.image.height} />}
      {/* sadržaj je sanitiziran na poslužitelju (whitelist oznaka) prije spremanja */}
      <div className="prose" dangerouslySetInnerHTML={{ __html: news.content }} />

      {news.related?.length > 0 && (
        <section className="section">
          <h2>Povezane vijesti</h2>
          <div className="grid grid-3">{news.related.map((n) => <NewsCard key={n.id} news={n} />)}</div>
        </section>
      )}
    </article>
  )
}
