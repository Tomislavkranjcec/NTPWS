import { useEffect, useMemo, useState } from 'react'
import { MapContainer, Marker, Popup, useMap, useMapEvents, Circle } from 'react-leaflet'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { Link } from 'react-router-dom'
import { MAP_CENTER, reportNo, STATUS } from '../utils/format'
import { categoryIconName, iconSvgString } from './Icon'
import { MiniStamps } from './Stamps'

// Rezervna rasterska podloga ako vektorski stil (OpenFreeMap) nije dostupan.
const FALLBACK_URL = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png'
const FALLBACK_ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> suradnici'

/** Prati data-theme na <html> (mijenja ga prekidač teme u zaglavlju). */
function useThemeName() {
  const read = () => (document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light')
  const [theme, setTheme] = useState(read)
  useEffect(() => {
    const obs = new MutationObserver(() => setTheme(read()))
    obs.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] })
    return () => obs.disconnect()
  }, [])
  return theme
}

/** Podloga u bojama KvartFixa; MapLibre se učitava lijeno, tek uz prvu kartu. */
function Tiles() {
  const map = useMap()
  const theme = useThemeName()
  useEffect(() => {
    let layer = null
    let cancelled = false
    import('./basemap')
      .then(({ createBasemap }) => createBasemap(theme))
      .catch(() => L.tileLayer(FALLBACK_URL, { attribution: FALLBACK_ATTRIBUTION, className: 'kf-fallback-tiles' }))
      .then((l) => {
        if (cancelled) return
        layer = l
        layer.addTo(map)
      })
    return () => {
      cancelled = true
      if (layer) map.removeLayer(layer)
    }
  }, [map, theme])

  // Kontejner karte može promijeniti veličinu nakon montiranja (raspored se slegne);
  // Leaflet to sam ne primijeti, pa vektorska podloga ostane uska.
  useEffect(() => {
    // pri napuštanju stranice kontejner se smanji na 0 – tada ne mjeriti (sloj karte se već uklanja)
    const ro = new ResizeObserver(() => {
      const el = map.getContainer()
      if (el.isConnected && el.offsetWidth > 0) map.invalidateSize({ pan: false })
    })
    ro.observe(map.getContainer())
    return () => ro.disconnect()
  }, [map])
  return null
}

const iconCache = new Map()
/** Oznaka na karti: crtež kategorije u boji kategorije, prsten u boji statusa, „igla” prema točki. */
export function reportIcon(category, status, big = false, hot = false) {
  const glyph = categoryIconName(category)
  const key = `${category?.color}|${glyph}|${status}|${big}|${hot}`
  if (!iconCache.has(key)) {
    const size = big ? 44 : 34
    const h = size + 8
    iconCache.set(key, L.divIcon({
      className: `map-pin-wrap${hot ? ' is-hot' : ''}`,
      html: `<div class="map-pin ${status === 'rijesena' || status === 'odbijena' ? 'resolved' : ''}" style="--c:${category?.color ?? 'var(--ink)'};--s:${STATUS[status]?.color ?? 'var(--ink)'}">${iconSvgString(glyph)}</div>`,
      iconSize: [size, h],
      iconAnchor: [size / 2, h],
      popupAnchor: [0, -h],
    }))
  }
  return iconCache.get(key)
}

const pickIcon = L.divIcon({
  className: 'map-pin-wrap',
  html: `<div class="map-pin pick">${iconSvgString('pin')}</div>`,
  iconSize: [44, 52],
  iconAnchor: [22, 52],
})

function FitBounds({ points }) {
  const map = useMap()
  useEffect(() => {
    if (points.length > 1) {
      map.fitBounds(L.latLngBounds(points.map((p) => [p.lat, p.lng])), { padding: [40, 40], maxZoom: 15, animate: false })
    }
  }, [points, map])
  return null
}

/** Karta s više prijava (popis, početna, karta grada). */
export function ReportsMap({ points, height = 480, fit = true, hotId = null }) {
  const memoPoints = useMemo(() => points ?? [], [points])
  return (
    <div className={`map-frame ${hotId ? 'maps-dim' : ''}`} style={{ height }}>
      <MapContainer center={MAP_CENTER} zoom={13} scrollWheelZoom style={{ height: '100%' }}>
        <Tiles />
        {fit && <FitBounds points={memoPoints} />}
        {memoPoints.map((p) => (
          <Marker key={p.id} position={[p.lat, p.lng]} icon={reportIcon(p.category, p.status, false, p.id === hotId)}>
            <Popup>
              <div className="popup">
                <strong>{p.title}</strong>
                <span className="muted small">Prijava {reportNo(p.id)} · {p.category.name}</span>
                <span className="row-wrap"><MiniStamps status={p.status} /> <span className="badge" style={{ '--c': STATUS[p.status]?.color }}>{STATUS[p.status]?.label}</span></span>
                <span className="muted small">{p.votesCount} {p.votesCount === 1 ? 'građanin' : 'građana'} „I mene muči”</span>
                <Link to={`/prijave/${p.id}`} className="go">Otvori prijavu</Link>
              </div>
            </Popup>
          </Marker>
        ))}
      </MapContainer>
    </div>
  )
}

/** Mala karta s jednom prijavom. */
export function SingleMap({ lat, lng, category, status, height = 260 }) {
  return (
    <div className="map-frame" style={{ height }}>
      <MapContainer center={[lat, lng]} zoom={16} scrollWheelZoom={false} style={{ height: '100%' }}>
        <Tiles />
        <Marker position={[lat, lng]} icon={reportIcon(category, status, true)} />
      </MapContainer>
    </div>
  )
}

function ClickHandler({ onPick }) {
  useMapEvents({ click: (e) => onPick({ lat: e.latlng.lat, lng: e.latlng.lng }) })
  return null
}

function Recenter({ position }) {
  const map = useMap()
  useEffect(() => {
    if (position) map.setView([position.lat, position.lng], Math.max(map.getZoom(), 16))
  }, [position, map])
  return null
}

/** Odabir lokacije klikom (ili povlačenjem oznake). Prikazuje i obližnje prijave. */
export function LocationPicker({ value, onChange, nearby = [], height = 380 }) {
  return (
    <div className="map-frame picker" style={{ height }}>
      <MapContainer center={value ? [value.lat, value.lng] : MAP_CENTER} zoom={value ? 16 : 13} scrollWheelZoom style={{ height: '100%' }}>
        <Tiles />
        <ClickHandler onPick={onChange} />
        <Recenter position={value} />
        {nearby.map((p) => (
          <Marker key={p.id} position={[p.lat, p.lng]} icon={reportIcon(p.category, p.status)} opacity={0.75}>
            <Popup><strong>{p.title}</strong><br />{p.distance} m · <Link to={`/prijave/${p.id}`} target="_blank">otvori</Link></Popup>
          </Marker>
        ))}
        {value && (
          <>
            <Circle center={[value.lat, value.lng]} radius={150} pathOptions={{ color: '#1f6b46', weight: 1.5, dashArray: '4 5', fillOpacity: 0.05 }} />
            <Marker
              position={[value.lat, value.lng]}
              icon={pickIcon}
              draggable
              eventHandlers={{ dragend: (e) => { const ll = e.target.getLatLng(); onChange({ lat: ll.lat, lng: ll.lng }) } }}
            />
          </>
        )}
      </MapContainer>
    </div>
  )
}
