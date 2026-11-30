import { Fragment } from 'react'

/**
 * Ikone KvartFixa – crtane jednim potezom (24 × 24, potez 1.75, zaobljeni krajevi),
 * kao da su otisnute istom tintom kao i žigovi. Bez emojija i bez vanjske biblioteke.
 */
const P = {
  pin: <><path d="M12 21s-6.5-6.2-6.5-11.2a6.5 6.5 0 0 1 13 0C18.5 14.8 12 21 12 21Z" /><circle cx="12" cy="9.8" r="2.3" /></>,
  map: <><path d="M3.5 6.5 9 4l6 2.5L20.5 4v13.5L15 20l-6-2.5L3.5 20V6.5Z" /><path d="M9 4v13.5M15 6.5V20" /></>,
  list: <><path d="M8.5 6.5h12M8.5 12h12M8.5 17.5h12" /><path d="M4 6.5h.5M4 12h.5M4 17.5h.5" /></>,
  search: <><circle cx="10.5" cy="10.5" r="6" /><path d="m15 15 5.5 5.5" /></>,
  bell: <><path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15l1.5-2Z" /><path d="M10 20.5a2 2 0 0 0 4 0" /></>,
  bellOff: <><path d="M6 16.5V11a6 6 0 0 1 9.4-4.9M18 11v5.5l1.5 2H8" /><path d="M10 20.5a2 2 0 0 0 4 0M4 4l16 16" /></>,
  link: <><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1" /><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1" /></>,
  edit: <><path d="M4 20h4L19 9l-4-4L4 16v4Z" /><path d="m13.5 6.5 4 4" /></>,
  trash: <><path d="M4.5 7h15M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13" /><path d="M10.5 11v5.5M13.5 11v5.5" /></>,
  camera: <><path d="M4 8h3.5L9 5.5h6L16.5 8H20v11H4V8Z" /><circle cx="12" cy="13.2" r="3.4" /></>,
  image: <><rect x="4" y="5" width="16" height="14" rx="1" /><circle cx="9" cy="10" r="1.6" /><path d="m4.5 17 5-4.5 3.5 3 2.5-2L20 17" /></>,
  locate: <><circle cx="12" cy="12" r="6.5" /><circle cx="12" cy="12" r="2" /><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3" /></>,
  alert: <><path d="M12 4 21 19.5H3L12 4Z" /><path d="M12 10v4.5M12 17v.3" /></>,
  info: <><circle cx="12" cy="12" r="8.5" /><path d="M12 11v5.5M12 8v.3" /></>,
  check: <path d="m5 12.5 4.5 4.5L19 7.5" />,
  close: <path d="M6 6l12 12M18 6 6 18" />,
  chevronLeft: <path d="M14.5 6 8.5 12l6 6" />,
  chevronRight: <path d="m9.5 6 6 6-6 6" />,
  arrowRight: <path d="M4.5 12h15M14 6.5l5.5 5.5-5.5 5.5" />,
  arrowLeft: <path d="M19.5 12h-15M10 6.5 4.5 12l5.5 5.5" />,
  external: <><path d="M13 4.5h6.5V11M19.5 4.5l-8 8" /><path d="M17 14v5.5H4.5V7H10" /></>,
  sun: <><circle cx="12" cy="12" r="4" /><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4" /></>,
  moon: <path d="M19.5 14.5A8 8 0 1 1 9.5 4.5a6.5 6.5 0 0 0 10 10Z" />,
  menu: <path d="M4 7h16M4 12h16M4 17h16" />,
  plus: <path d="M12 5v14M5 12h14" />,
  metoo: <><circle cx="9" cy="8" r="3.2" /><path d="M3.5 19.5a5.5 5.5 0 0 1 11 0" /><path d="M18 8.5v6M15 11.5h6" /></>,
  comment: <path d="M4.5 5.5h15v10h-8l-4.5 3.5v-3.5h-2.5v-10Z" />,
  clock: <><circle cx="12" cy="12" r="8.5" /><path d="M12 7.5V12l3 2" /></>,
  user: <><circle cx="12" cy="8.5" r="3.5" /><path d="M5 20a7 7 0 0 1 14 0" /></>,
  users: <><circle cx="9" cy="8.5" r="3.2" /><path d="M3 19.5a6 6 0 0 1 12 0" /><path d="M15.5 5.6a3.2 3.2 0 0 1 0 6M17.5 14a6 6 0 0 1 3.5 5.5" /></>,
  lock: <><rect x="5" y="10.5" width="14" height="9.5" rx="1" /><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5" /></>,
  news: <><path d="M4.5 5.5h12v13a1.5 1.5 0 0 0 1.5 1.5H6a1.5 1.5 0 0 1-1.5-1.5v-13Z" /><path d="M16.5 9h3v9.5a1.5 1.5 0 0 1-3 0M7.5 9h6M7.5 12.5h6M7.5 16h4" /></>,
  inbox: <><path d="M4 13.5 6.5 5h11l2.5 8.5V19H4v-5.5Z" /><path d="M4 13.5h4.5l1 2h5l1-2H20" /></>,
  compass: <><circle cx="12" cy="12" r="8.5" /><path d="m15.5 8.5-2 5-5 2 2-5 5-2Z" /></>,
  offline: <><path d="M3.5 9a13 13 0 0 1 17 0M6.5 12.5a8.5 8.5 0 0 1 11 0M9.5 16a4 4 0 0 1 5 0" /><path d="M12 19.5v.3M4 4l16 16" /></>,
  star: <path d="m12 4 2.4 5 5.4.6-4 3.7 1.1 5.4L12 16l-4.9 2.7 1.1-5.4-4-3.7 5.4-.6L12 4Z" />,
  chart: <><path d="M4.5 4.5v15h15" /><path d="M8.5 15.5v-4M12.5 15.5V8M16.5 15.5v-6" /></>,
  queue: <><rect x="4.5" y="4.5" width="15" height="15" rx="1" /><path d="M8 9h8M8 12.5h8M8 16h5" /></>,
  tag: <><path d="M4.5 4.5h7l8 8-7 7-8-8v-7Z" /><circle cx="8.5" cy="8.5" r="1.3" /></>,
  folder: <path d="M4 6.5h6l1.5 2H20v10H4V6.5Z" />,
  log: <><path d="M6.5 3.5h11v17h-11z" /><path d="M9.5 8h5M9.5 11.5h5M9.5 15h3" /></>,
  quote: <path d="M5 17.5c2.5-1 3.5-3 3.5-5.5H5V6.5h5v5c0 3.5-1.5 6-5 7M14 17.5c2.5-1 3.5-3 3.5-5.5H14V6.5h5v5c0 3.5-1.5 6-5 7" />,
  undo: <><path d="M9 14 4.5 9.5 9 5" /><path d="M4.5 9.5H15a4.5 4.5 0 0 1 0 9h-3" /></>,
  redo: <><path d="m15 14 4.5-4.5L15 5" /><path d="M19.5 9.5H9a4.5 4.5 0 0 0 0 9h3" /></>,
  wrench: <path d="M14.5 4.5a4.5 4.5 0 0 0-4.3 5.8L4.5 16v3.5H8l5.7-5.7a4.5 4.5 0 0 0 5.8-4.3l-2.5 2.5-3-.5-.5-3 2.5-2.5a4.5 4.5 0 0 0-1.5-.5Z" />,
  // kategorije prijava
  road: <><path d="M8 3.5 4.5 20.5M16 3.5l3.5 17" /><path d="M12 4.5v2.5M12 10.5v3M12 17v3" /></>,
  lamp: <><path d="M9 21h6M12 21V9" /><path d="M12 9c0-3 2-5 5-5h1.5" /><path d="M16 4h5l-1 3.5h-3L16 4Z" /></>,
  bin: <><path d="M5 7.5h14M10 7.5V5h4v2.5M6.5 7.5l1 12.5h9l1-12.5" /><path d="M10 11v6M14 11v6" /></>,
  tree: <><path d="M12 21v-5" /><path d="M12 3.5 6.5 11h3l-3.5 5h12l-3.5-5h3L12 3.5Z" /></>,
  swing: <><path d="M3.5 4.5h17M6 4.5 4 20.5M18 4.5l2 16" /><path d="M10 4.5V14M14 4.5V14M9 14h6" /></>,
  drop: <path d="M12 3.5s6 6.4 6 10.5a6 6 0 0 1-12 0c0-4.1 6-10.5 6-10.5Z" />,
  sign: <><path d="M12 21v-6.5" /><path d="M12 3 20 9.5 12 16 4 9.5 12 3Z" /></>,
  spray: <><rect x="7" y="9" width="7" height="11.5" rx="1" /><path d="M8.5 9V6.5h4V9M10.5 6.5V4.5h3" /><path d="M17 5h.3M19.5 3.5h.3M19.5 6.5h.3M17 8h.3" /></>,
  dots: <><circle cx="6" cy="12" r="1.2" /><circle cx="12" cy="12" r="1.2" /><circle cx="18" cy="12" r="1.2" /></>,
}

const CATEGORY_ICON = {
  'ceste-i-nogostupi': 'road',
  'javna-rasvjeta': 'lamp',
  'otpad-i-cistoca': 'bin',
  'zelene-povrsine': 'tree',
  'djecja-igralista': 'swing',
  'vodovod-i-odvodnja': 'drop',
  'prometna-signalizacija': 'sign',
  'vandalizam-i-grafiti': 'spray',
}
/** Crteži koje administrator može dodijeliti kategoriji (spremaju se u polje `icon`, najviše 8 znakova). */
export const CATEGORY_GLYPHS = [
  ['road', 'Cesta'], ['lamp', 'Rasvjeta'], ['bin', 'Otpad'], ['tree', 'Zelenilo'], ['swing', 'Igralište'],
  ['drop', 'Voda'], ['sign', 'Znak'], ['spray', 'Grafiti'], ['dots', 'Ostalo'],
]
const GLYPH_SET = new Set(CATEGORY_GLYPHS.map(([k]) => k))

const slugify = (s = '') => s.toLowerCase().replace(/đ/g, 'd').normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')
/** Prima slug ili objekt kategorije (neki API odgovori nemaju slug, pa se izvodi iz naziva). */
export const categoryIconName = (c) => {
  if (c && typeof c === 'object' && GLYPH_SET.has(c.icon)) return c.icon
  return CATEGORY_ICON[typeof c === 'string' ? c : c?.slug ?? slugify(c?.name)] ?? 'dots'
}

export default function Icon({ name, size = 20, className = '', title, ...rest }) {
  return (
    <svg
      className={`icon ${className}`}
      width={size}
      height={size}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.75"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden={title ? undefined : true}
      role={title ? 'img' : undefined}
      focusable="false"
      {...rest}
    >
      {title && <title>{title}</title>}
      {P[name] ?? P.dots}
    </svg>
  )
}

/** Ista ikona kao HTML niz – za Leaflet oznake koje nisu React komponente. */
const toSvgString = (node) => {
  const nodes = node.type === Fragment ? [].concat(node.props.children) : [node]
  return nodes.map((n) => `<${n.type} ${Object.entries(n.props).map(([k, v]) => `${k}="${v}"`).join(' ')}/>`).join('')
}
export function iconSvgString(name, size = 16) {
  return `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${toSvgString(P[name] ?? P.dots)}</svg>`
}
