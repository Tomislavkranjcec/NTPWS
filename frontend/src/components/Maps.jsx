import { useEffect, useMemo } from 'react'
import { MapContainer, Marker, Popup, TileLayer, useMap, useMapEvents, Circle } from 'react-leaflet'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { Link } from 'react-router-dom'
import { MAP_CENTER, STATUS } from '../utils/format'

const TILE_URL = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png'
const ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> suradnici'

const iconCache = new Map()
/** Oznaka na karti: boja kategorije + ikona, obrub prema statusu. */
export function reportIcon(category, status, big = false) {
  const key = `${category?.color}|${category?.icon}|${status}|${big}`
  if (!iconCache.has(key)) {
    const size = big ? 44 : 34
    iconCache.set(key, L.divIcon({
      className: 'map-pin-wrap',
      html: `<div class="map-pin ${status === 'rijesena' ? 'resolved' : ''}" style="--c:${category?.color ?? '#3b82f6'};--s:${STATUS[status]?.color ?? '#3b82f6'};width:${size}px;height:${size}px"><span>${category?.icon ?? '📍'}</span></div>`,
      iconSize: [size, size],
      iconAnchor: [size / 2, size],
      popupAnchor: [0, -size],
    }))
  }
  return iconCache.get(key)
}

const pickIcon = L.divIcon({
  className: 'map-pin-wrap',
  html: '<div class="map-pin pick" style="width:44px;height:44px"><span>📍</span></div>',
  iconSize: [44, 44],
  iconAnchor: [22, 44],
})

function FitBounds({ points }) {
  const map = useMap()
  useEffect(() => {
    if (points.length > 1) {
      map.fitBounds(L.latLngBounds(points.map((p) => [p.lat, p.lng])), { padding: [40, 40], maxZoom: 15 })
    }
  }, [points, map])
  return null
}

/** Karta s više prijava (popis, početna, karta grada). */
export function ReportsMap({ points, height = 480, fit = true }) {
  const memoPoints = useMemo(() => points ?? [], [points])
  return (
    <div className="map-frame" style={{ height }}>
      <MapContainer center={MAP_CENTER} zoom={13} scrollWheelZoom style={{ height: '100%' }}>
        <TileLayer url={TILE_URL} attribution={ATTRIBUTION} />
        {fit && <FitBounds points={memoPoints} />}
        {memoPoints.map((p) => (
          <Marker key={p.id} position={[p.lat, p.lng]} icon={reportIcon(p.category, p.status)}>
            <Popup>
              <div className="popup">
                <strong>{p.category.icon} {p.title}</strong>
                <div><span className="badge" style={{ '--c': STATUS[p.status]?.color }}>{STATUS[p.status]?.label}</span> 👍 {p.votesCount}</div>
                <Link to={`/prijave/${p.id}`}>Otvori prijavu →</Link>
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
        <TileLayer url={TILE_URL} attribution={ATTRIBUTION} />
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
        <TileLayer url={TILE_URL} attribution={ATTRIBUTION} />
        <ClickHandler onPick={onChange} />
        <Recenter position={value} />
        {nearby.map((p) => (
          <Marker key={p.id} position={[p.lat, p.lng]} icon={reportIcon(p.category, p.status)} opacity={0.75}>
            <Popup><strong>{p.title}</strong><br />{p.distance} m · <Link to={`/prijave/${p.id}`} target="_blank">otvori</Link></Popup>
          </Marker>
        ))}
        {value && (
          <>
            <Circle center={[value.lat, value.lng]} radius={150} pathOptions={{ color: '#0f766e', weight: 1, fillOpacity: 0.06 }} />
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
