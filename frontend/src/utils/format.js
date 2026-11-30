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

// Boje su CSS varijable (styles.css) kako bi se prilagodile svijetloj i tamnoj temi.
// `stamp` je tekst datumskog žiga u nizu žigova prijave.
export const STATUS = {
  nova: { label: 'Nova', color: 'var(--st-nova)', stamp: 'Zaprimljena' },
  potvrdena: { label: 'Potvrđena', color: 'var(--st-potvrdena)', stamp: 'Potvrđena' },
  u_tijeku: { label: 'U tijeku', color: 'var(--st-u-tijeku)', stamp: 'U tijeku' },
  rijesena: { label: 'Riješena', color: 'var(--st-rijesena)', stamp: 'Riješena' },
  odbijena: { label: 'Odbijena', color: 'var(--st-odbijena)', stamp: 'Odbijena' },
}
/** Redoslijed žigova; odbijena prijava zatvara niz crvenim žigom. */
export const STAMP_ORDER = ['nova', 'potvrdena', 'u_tijeku', 'rijesena']

export const PRIORITY = {
  niska: { label: 'Niska', color: 'var(--pr-niska)' },
  srednja: { label: 'Srednja', color: 'var(--pr-srednja)' },
  visoka: { label: 'Visoka', color: 'var(--pr-visoka)' },
  hitna: { label: 'Hitna', color: 'var(--pr-hitna)' },
}

export const NEWS_STATUS = {
  draft: { label: 'Nacrt', color: 'var(--muted)' },
  published: { label: 'Objavljeno', color: 'var(--st-rijesena)' },
  withdrawn: { label: 'Povučeno', color: 'var(--st-u-tijeku)' },
}

/** Broj prijave kao na potvrdi: 0014. */
export const reportNo = (id) => String(id).padStart(4, '0')
const shortFmt = new Intl.DateTimeFormat('hr-HR', { day: 'numeric', month: 'numeric' })
/** Datum za žig: „27. 8.” */
export const stampDate = (iso) => (iso ? shortFmt.format(new Date(iso)) : '')

export const ROLE_LABELS = {
  korisnik: 'Korisnik',
  referent: 'Komunalni referent',
  urednik: 'Urednik',
  administrator: 'Administrator',
}

export function badgeFor(points) {
  if (points >= 200) return { name: 'Čuvar grada', next: null }
  if (points >= 100) return { name: 'Heroj kvarta', next: 200 }
  if (points >= 40) return { name: 'Aktivni građanin', next: 100 }
  if (points >= 10) return { name: 'Brižni susjed', next: 40 }
  return { name: 'Početnik', next: 10 }
}

export const MAP_CENTER = [45.815, 15.9819]
