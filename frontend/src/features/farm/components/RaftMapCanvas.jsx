import { AlertCircle, Crosshair, RotateCcw } from 'lucide-react'
import { OSM_TILE_CONFIG } from '../../discovery'
import { RAFT_LOCATION_COPY } from '../constants/raftLocationCopy'

/**
 * Khung bản đồ Leaflet nội tuyến trong modal bè nuôi (gồm hướng dẫn bàn phím, overlay loading/lỗi và ghi công OSM).
 * @param {{
 *   containerRef: { current: HTMLElement | null },
 *   mapStatus: 'idle' | 'loading' | 'ready' | 'error',
 *   disabled?: boolean,
 *   onPinAtCenter: () => void,
 *   onRetry: () => void,
 * }} props
 */
export function RaftMapCanvas({ containerRef, mapStatus, disabled = false, onPinAtCenter, onRetry }) {
  return (
    <div id="raft-map-picker-panel" className="raft-map-panel">
      <div className="raft-map-panel__controls">
        <p className="farm-field__hint">{RAFT_LOCATION_COPY.mapInstruction}</p>
        <button
          type="button"
          className="farm-btn farm-btn--secondary raft-location-btn"
          disabled={disabled || mapStatus !== 'ready'}
          onClick={onPinAtCenter}
        >
          <Crosshair size={16} aria-hidden="true" focusable="false" />
          <span>{RAFT_LOCATION_COPY.pinAtCenterButton}</span>
        </button>
      </div>

      <div className="raft-map-frame">
        <div className="raft-map-stage">
          <div
            ref={containerRef}
            className="raft-map-canvas"
            role="region"
            aria-label={RAFT_LOCATION_COPY.mapRegionLabel}
          />

          {mapStatus === 'loading' ? (
            <div className="raft-map-overlay" role="status" aria-live="polite">
              <span>{RAFT_LOCATION_COPY.mapLoading}</span>
            </div>
          ) : null}

          {mapStatus === 'error' ? (
            <div className="raft-map-overlay raft-map-overlay--error" role="alert">
              <p className="raft-map-overlay__text">
                <AlertCircle size={18} aria-hidden="true" focusable="false" />
                <span>{RAFT_LOCATION_COPY.mapError}</span>
              </p>
              <button type="button" className="farm-btn farm-btn--secondary" onClick={onRetry}>
                <RotateCcw size={16} aria-hidden="true" focusable="false" />
                <span>{RAFT_LOCATION_COPY.mapRetry}</span>
              </button>
            </div>
          ) : null}
        </div>

        <p className="raft-map-attribution">
          Nguồn bản đồ nền: {OSM_TILE_CONFIG.attribution}
        </p>
      </div>
    </div>
  )
}
