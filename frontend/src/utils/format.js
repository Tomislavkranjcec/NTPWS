const dateFmt = new Intl.DateTimeFormat('hr-HR', { day: 'numeric', month: 'long', year: 'numeric' })
const dateTimeFmt = new Intl.DateTimeFormat('hr-HR', { day: 'numeric', month: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' })
const rtf = new Intl.RelativeTimeFormat('hr', { numeric: 'auto' })

export const formatDate = (iso) => (iso ? dateFmt.format(new Date(iso)) : '')
export const formatDateTime = (iso) => (iso ? dateTimeFmt.format(new Date(iso)) : '')

export function timeAgo(iso) {
  if (!iso) return ''
  const diff = (new Date(iso).getTime() - Date.now()) / 1000
  const units = [
    ['year', 31536000], ['month', 2592000], ['week', 604800], ['day', 86400], ['hour', 3600], ['minute', 60],
  ]
  for (const [unit, sec] of units) {
    if (Math.abs(diff) >= sec) return rtf.format(Math.round(diff / sec), unit)
  }
  return 'upravo sada'
}

export function formatDuration(hours) {
  if (hours === null || hours === undefined) return '—'
  if (hours < 24) return `${Math.round(hours)} h`
  const days = hours / 24
  return `${days.toFixed(days < 10 ? 1 : 0).replace('.', ',')} dana`
}

export const STATUS = {
  nova: { label: 'Nova', color: '#3b82f6', icon: '🆕' },
  potvrdena: { label: 'Potvrđena', color: '#8b5cf6', icon: '✔️' },
  u_tijeku: { label: 'U tijeku', color: '#f59e0b', icon: '🛠️' },
  rijesena: { label: 'Riješena', color: '#10b981', icon: '✅' },
  odbijena: { label: 'Odbijena', color: '#6b7280', icon: '⛔' },
}

export const PRIORITY = {
  niska: { label: 'Niska', color: '#64748b' },
  srednja: { label: 'Srednja', color: '#0ea5e9' },
  visoka: { label: 'Visoka', color: '#f97316' },
  hitna: { label: 'Hitna', color: '#dc2626' },
}

export const NEWS_STATUS = {
  draft: { label: 'Nacrt', color: '#64748b' },
  published: { label: 'Objavljeno', color: '#10b981' },
  withdrawn: { label: 'Povučeno', color: '#f97316' },
}

export const ROLE_LABELS = {
  korisnik: 'Korisnik',
  referent: 'Komunalni referent',
  urednik: 'Urednik',
  administrator: 'Administrator',
}

export function badgeFor(points) {
  if (points >= 200) return { name: 'Čuvar grada', icon: '🏆' }
  if (points >= 100) return { name: 'Heroj kvarta', icon: '🦸' }
  if (points >= 40) return { name: 'Aktivni građanin', icon: '⭐' }
  if (points >= 10) return { name: 'Brižni susjed', icon: '🏡' }
  return { name: 'Početnik', icon: '🌱' }
}

export const MAP_CENTER = [45.815, 15.9819]
