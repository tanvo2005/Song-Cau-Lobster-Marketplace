import { loadLeaflet } from '../../../lib/leafletLoader'
import { MAP_LAYER_DOMAINS, OSM_TILE_CONFIG, SONG_CAU_DEFAULT_VIEW } from '../../discovery'
import { RAFT_LOCATION_CONFIG, isValidCoordinatePair } from '../constants/raftLocationConfig'

/**
 * Tạo biểu tượng ghim tùy chỉnh bằng L.divIcon (tránh ảnh PNG mặc định của Leaflet bị lỗi dưới Vite).
 * @param {Record<string, any>} L
 */
function createRaftPinIcon(L) {
  return L.divIcon({
    className: 'raft-map-pin-wrapper',
    html: '<span class="raft-map-pin" aria-hidden="true"></span>',
    iconSize: [28, 28],
    iconAnchor: [14, 14],
  })
}

/**
 * Khởi tạo lớp bản đồ chọn vị trí bè nuôi (Chức năng C - chỉ dùng nội bộ trong form chủ hộ).
 * Dùng chung loader Leaflet và cấu hình tile/tâm mặc định từ mapConfig.
 * @param {HTMLElement} container
 * @param {{
 *   initialPin?: { latitude: number, longitude: number } | null,
 *   onCoordinateChange?: (latitude: number, longitude: number) => void,
 * }} [options]
 */
export async function mountRaftMapPicker(container, options = {}) {
  const L = await loadLeaflet()
  const initialPin = options.initialPin ?? null
  const hasInitial = Boolean(
    initialPin && isValidCoordinatePair(initialPin.latitude, initialPin.longitude),
  )

  const map = L.map(container, {
    center: hasInitial
      ? [initialPin.latitude, initialPin.longitude]
      : [...SONG_CAU_DEFAULT_VIEW.center],
    zoom: hasInitial ? RAFT_LOCATION_CONFIG.PICKER_PIN_ZOOM : SONG_CAU_DEFAULT_VIEW.zoom,
    scrollWheelZoom: false,
  })

  L.tileLayer(OSM_TILE_CONFIG.url, {
    attribution: OSM_TILE_CONFIG.attribution,
    maxZoom: OSM_TILE_CONFIG.maxZoom,
  }).addTo(map)

  const raftLayerGroup = L.layerGroup()
  raftLayerGroup.addTo(map)
  if (container.dataset) {
    container.dataset.layerDomain = MAP_LAYER_DOMAINS.RAFTS
  }

  let marker = null
  const pinIcon = createRaftPinIcon(L)

  const notifyCoordinate = (lat, lng) => {
    if (typeof options.onCoordinateChange === 'function') {
      options.onCoordinateChange(lat, lng)
    }
  }

  const placeOrMoveMarker = (lat, lng, { pan = false, zoom = null } = {}) => {
    if (!isValidCoordinatePair(lat, lng)) {
      return
    }
    if (!marker) {
      marker = L.marker([lat, lng], {
        draggable: true,
        icon: pinIcon,
        keyboard: true,
        title: 'Vị trí bè nuôi (kéo để chỉnh)',
      })
      marker.on('dragend', () => {
        const position = marker.getLatLng()
        notifyCoordinate(position.lat, position.lng)
      })
      marker.addTo(raftLayerGroup)
    } else {
      marker.setLatLng([lat, lng])
    }

    if (pan) {
      const targetZoom =
        typeof zoom === 'number'
          ? zoom
          : Math.max(map.getZoom(), RAFT_LOCATION_CONFIG.PICKER_PIN_ZOOM)
      map.setView([lat, lng], targetZoom)
    }
  }

  if (hasInitial) {
    placeOrMoveMarker(initialPin.latitude, initialPin.longitude, { pan: false })
  }

  const handleMapClick = (event) => {
    const lat = event?.latlng?.lat
    const lng = event?.latlng?.lng
    if (!isValidCoordinatePair(lat, lng)) {
      return
    }
    placeOrMoveMarker(lat, lng, { pan: false })
    notifyCoordinate(lat, lng)
  }

  map.on('click', handleMapClick)

  return {
    setPin(lat, lng, pinOptions = {}) {
      placeOrMoveMarker(lat, lng, pinOptions)
    },
    clearPin() {
      if (marker) {
        marker.off('dragend')
        raftLayerGroup.clearLayers()
        marker = null
      }
    },
    getCenter() {
      const center = map.getCenter()
      return { latitude: center.lat, longitude: center.lng }
    },
    invalidateSize() {
      map.invalidateSize()
    },
    destroy() {
      map.off('click', handleMapClick)
      if (marker) {
        marker.off('dragend')
        marker = null
      }
      raftLayerGroup.clearLayers()
      map.remove()
    },
  }
}
