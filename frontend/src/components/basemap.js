/**
 * Podloga karte: vektorski OpenFreeMap (podaci OpenStreetMapa, bez ključa),
 * prebojan u paletu KvartFixa – karton povratnice kao tlo, ceste kao papir,
 * tinta za nazive. Učitava se lijeno (MapLibre je velik), tek kad se karta prikaže.
 */
import 'maplibre-gl/dist/maplibre-gl.css'
import { maplibreGL } from '@maplibre/maplibre-gl-leaflet'

const STYLE_URL = 'https://tiles.openfreemap.org/styles/positron'
export const ATTRIBUTION =
  '<a href="https://openfreemap.org" target="_blank" rel="noreferrer">OpenFreeMap</a> · ' +
  '&copy; <a href="https://www.openmaptiles.org/" target="_blank" rel="noreferrer">OpenMapTiles</a> · ' +
  '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noreferrer">OpenStreetMap</a> suradnici'

const PALETTE = {
  light: {
    ground: '#e8efdd', resid: '#e2eadb', park: '#d3e1c4', wood: '#cddcbd', building: '#dbe4cf', buildingLine: '#c8d5bd',
    water: '#b7cdc7', waterway: '#a4c0b9', minor: '#f7faf2', path: '#eef3e7', major: '#fcfdf9', motorway: '#fcfdf9',
    casing: '#c2d0b7', rail: '#c3cfba', railDash: '#eef3e7', boundary: '#8b9d84',
    text: '#4d5d52', place: '#16241c', waterText: '#4a6a63', halo: '#e8efdd',
  },
  dark: {
    ground: '#121e16', resid: '#14211a', park: '#17301f', wood: '#162c1e', building: '#1a291f', buildingLine: '#223529',
    water: '#0b1a1c', waterway: '#163338', minor: '#24372b', path: '#1c2d22', major: '#2e4537', motorway: '#36513f',
    casing: '#18271d', rail: '#2c3d31', railDash: '#1c2d22', boundary: '#4d6352',
    text: '#a3b39f', place: '#e2ead8', waterText: '#7fa6a0', halo: '#121e16',
  },
}

function lineColor(id, c) {
  if (id.startsWith('waterway')) return c.waterway
  if (id.startsWith('boundary')) return c.boundary
  if (id.includes('dashline')) return c.railDash
  if (id.startsWith('railway')) return c.rail
  if (id.includes('casing') || id.includes('subtle')) return c.casing
  if (id.includes('motorway')) return c.motorway
  if (id.includes('major')) return c.major
  if (id.includes('path')) return c.path
  if (id === 'road_pier') return c.ground
  return c.minor
}

function fillColor(id, c) {
  if (id === 'park') return c.park
  if (id === 'water') return c.water
  if (id.includes('wood')) return c.wood
  if (id.includes('residential')) return c.resid
  if (id === 'building') return c.building
  if (id.startsWith('aeroway')) return c.minor
  return c.ground
}

/** Prebojava stil sloj po sloj; geometriju, zoom i oznake ostavlja kakve jesu. */
function recolor(style, theme) {
  const c = PALETTE[theme]
  const layers = style.layers.map((l) => {
    // brojevi cesta u kućicama (10116, 1011…) građaninu su samo šum
    if (l.id.includes('shield')) return { ...l, layout: { ...(l.layout ?? {}), visibility: 'none' } }
    const paint = { ...(l.paint ?? {}) }
    if (l.type === 'background') paint['background-color'] = c.ground
    else if (l.type === 'fill') {
      paint['fill-color'] = fillColor(l.id, c)
      if (l.id === 'building') paint['fill-outline-color'] = c.buildingLine
    } else if (l.type === 'line') paint['line-color'] = lineColor(l.id, c)
    else if (l.type === 'symbol' && l.layout?.['text-field']) {
      paint['text-color'] = l.id.startsWith('water') ? c.waterText : l.id.startsWith('label_') ? c.place : c.text
      paint['text-halo-color'] = c.halo
      paint['text-halo-width'] = 1.4
    }
    return { ...l, paint }
  })
  return { ...style, layers }
}

let baseStyle = null
async function loadStyle() {
  if (!baseStyle) {
    const res = await fetch(STYLE_URL)
    if (!res.ok) throw new Error(`Stil karte nije dostupan (${res.status})`)
    baseStyle = await res.json()
  }
  return baseStyle
}

/** Leaflet sloj s vektorskom podlogom za zadanu temu ('light' | 'dark'). */
export async function createBasemap(theme) {
  const style = recolor(await loadStyle(), theme === 'dark' ? 'dark' : 'light')
  // plugin čita atribuciju iz attributionControl.customAttribution i prosljeđuje je Leafletu
  return maplibreGL({ style, attributionControl: { customAttribution: ATTRIBUTION }, interactive: false })
}
