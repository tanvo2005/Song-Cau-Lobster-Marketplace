import { useEffect, useMemo, useRef, useState } from 'react'
import { AlertCircle, Info, Lock, RotateCcw } from 'lucide-react'
import { loadLeaflet } from '../../../lib/leafletLoader'
import { formatQuantityKg } from '../../supply/constants/supplyConstants'
import {
  MAP_LAYER_DOMAINS,
  OSM_TILE_CONFIG,
  SONG_CAU_DEFAULT_VIEW,
  hasVerifiedCoordinates,
} from '../constants/mapConfig'

/**
 * Tạo nội dung popup an toàn bằng DOM API (không ghép chuỗi HTML để chống XSS).
 * @param {Record<string, any>} area
 * @returns {HTMLElement}
 */
function buildSafeAreaPopupNode(area) {
  const wrapper = document.createElement('div')
  wrapper.className = 'map-popup'

  const title = document.createElement('strong')
  title.textContent = String(area.name || '')
  wrapper.appendChild(title)

  const summary = document.createElement('p')
  summary.textContent = `${area.open_listings_count ?? 0} nguồn cung đang mở · ${formatQuantityKg(area.total_available_quantity_kg)}`
  wrapper.appendChild(summary)

  return wrapper
}

/**
 * Khung bản đồ Leaflet + OpenStreetMap chỉ hiển thị cấp khu vực hành chính (Chức năng A - S3-06).
 * Tách lớp dữ liệu `areas` vào layerGroup riêng để sẵn sàng mở rộng độc lập cho
 * định vị người dùng (Chức năng B) và định vị bè nuôi có phân quyền (Chức năng C) ở giai đoạn sau.
 * @param {{
 *   areas: Array<Record<string, any>>,
 *   selectedAreaId?: number | null,
 *   onSelectArea?: (areaId: number) => void,
 *   compact?: boolean
 * }} props
 */
export function AreaMapPanel({ areas, selectedAreaId = null, onSelectArea, compact = false }) {
  const containerRef = useRef(null)
  const leafletRef = useRef(null)
  const mapRef = useRef(null)
  const areaLayerGroupRef = useRef(null)
  const [mapLoadState, setMapLoadState] = useState('loading')
  const [reloadTick, setReloadTick] = useState(0)

  const safeAreas = useMemo(() => (Array.isArray(areas) ? areas : []), [areas])
  const areasWithCoords = safeAreas.filter((area) => hasVerifiedCoordinates(area))
  const hasMissingCoords = safeAreas.length > 0 && areasWithCoords.length < safeAreas.length

  useEffect(() => {
    const container = containerRef.current
    if (!container) return undefined

    let active = true
    setMapLoadState('loading')

    loadLeaflet()
      .then((L) => {
        if (!active || !containerRef.current) return

        const map = L.map(containerRef.current, {
          center: [...SONG_CAU_DEFAULT_VIEW.center],
          zoom: SONG_CAU_DEFAULT_VIEW.zoom,
          scrollWheelZoom: false,
        })
        L.tileLayer(OSM_TILE_CONFIG.url, {
          attribution: OSM_TILE_CONFIG.attribution,
          maxZoom: OSM_TILE_CONFIG.maxZoom,
        }).addTo(map)
        const areaLayerGroup = L.layerGroup()
        areaLayerGroup.addTo(map)

        leafletRef.current = L
        mapRef.current = map
        areaLayerGroupRef.current = areaLayerGroup
        setMapLoadState('ready')
      })
      .catch(() => {
        if (active) setMapLoadState('error')
      })

    return () => {
      active = false
      leafletRef.current = null
      areaLayerGroupRef.current = null
      mapRef.current?.remove()
      mapRef.current = null
    }
  }, [reloadTick])

  useEffect(() => {
    const L = leafletRef.current
    const map = mapRef.current
    const layerGroup = areaLayerGroupRef.current
    if (mapLoadState !== 'ready' || !L || !map || !layerGroup) {
      return
    }

    layerGroup.clearLayers()

    let selectedWithCoords = null

    for (const area of safeAreas) {
      if (!hasVerifiedCoordinates(area)) {
        continue
      }

      const isSelected = selectedAreaId !== null && area.id === selectedAreaId
      if (isSelected) {
        selectedWithCoords = area
      }

      const marker = L.circleMarker([area.latitude, area.longitude], {
        radius: isSelected ? 12 : 9,
        weight: 2,
        opacity: 1,
        fillOpacity: 0.75,
        className: isSelected ? 'map-area-marker map-area-marker--selected' : 'map-area-marker',
      })

      marker.bindPopup(buildSafeAreaPopupNode(area))
      if (typeof onSelectArea === 'function') {
        marker.on('click', () => onSelectArea(area.id))
      }
      marker.addTo(layerGroup)
    }

    if (selectedWithCoords) {
      map.setView(
        [selectedWithCoords.latitude, selectedWithCoords.longitude],
        SONG_CAU_DEFAULT_VIEW.selectedZoom,
      )
    }
  }, [safeAreas, selectedAreaId, onSelectArea, mapLoadState])

  return (
    <div className={`map-panel${compact ? ' map-panel--compact' : ''}`} data-layer-domain={MAP_LAYER_DOMAINS.AREAS}>
      <div className="map-panel__frame">
        <div className="map-panel__stage">
          <div
            ref={containerRef}
            className="map-panel__canvas"
            role="region"
            aria-label="Bản đồ khu vực nuôi trồng Sông Cầu"
          />

          {mapLoadState === 'loading' ? (
            <div className="map-panel__overlay" role="status" aria-live="polite">
              <span>Đang tải bản đồ...</span>
            </div>
          ) : null}

          {mapLoadState === 'error' ? (
            <div className="map-panel__overlay map-panel__overlay--error" role="alert">
              <p className="map-panel__overlay-text">
                <AlertCircle size={18} aria-hidden="true" focusable="false" />
                <span>Không thể tải bản đồ lúc này.</span>
              </p>
              <button
                type="button"
                className="map-panel__retry-btn"
                onClick={() => setReloadTick((tick) => tick + 1)}
              >
                <RotateCcw size={16} aria-hidden="true" focusable="false" />
                <span>Thử tải lại bản đồ</span>
              </button>
            </div>
          ) : null}
        </div>

        <p className="map-panel__attribution">
          Nguồn bản đồ nền: {OSM_TILE_CONFIG.attribution}
        </p>
      </div>

      {hasMissingCoords ? (
        <p className="map-panel__coord-note" role="status">
          <Info size={16} aria-hidden="true" focusable="false" />
          <span>
            Một số phường/xã hiện chưa có tọa độ tâm xác thực nên chưa hiển thị điểm ghim trên bản đồ; bạn vẫn có thể theo dõi số liệu thực tế và lọc nguồn cung trực tiếp ở danh sách bên cạnh.
          </span>
        </p>
      ) : null}

      <p className="detail-privacy-box">
        <Lock size={16} aria-hidden="true" focusable="false" />
        <span>
          Bản đồ chỉ hiển thị thông tin theo khu vực hành chính nhằm bảo vệ quyền riêng tư vị trí bè nuôi.
        </span>
      </p>
    </div>
  )
}
