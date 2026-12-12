import { useCallback, useMemo, useState } from 'react'
import { AlertCircle, AlertTriangle, LocateFixed, Lock, MapPin, Trash2 } from 'lucide-react'
import { SONG_CAU_DEFAULT_VIEW } from '../../discovery'
import { LOCATION_PRIVACY_META } from '../constants/farmConstants'
import {
  RAFT_LOCATION_CONFIG,
  calculateDistanceKm,
  formatCoordinateValue,
  isValidCoordinatePair,
  parseCoordinateInput,
} from '../constants/raftLocationConfig'
import {
  RAFT_LOCATION_COPY,
  formatDistanceWarning,
  formatGeoSuccessMessage,
  formatLowAccuracyWarning,
} from '../constants/raftLocationCopy'
import { useDeviceGeolocation } from '../hooks/useDeviceGeolocation'
import { useRaftMapPicker } from '../hooks/useRaftMapPicker'
import { RaftCoordinateInputs } from './RaftCoordinateInputs'
import { RaftMapCanvas } from './RaftMapCanvas'
import { StatusBadge } from './StatusBadge'

/**
 * Khối định vị thiết bị, chọn vị trí bè trên bản đồ Leaflet và nhập tọa độ 2 chiều.
 */
export function RaftLocationPicker({
  latitude,
  longitude,
  latitudeError = '',
  longitudeError = '',
  disabled = false,
  onLatitudeChange,
  onLongitudeChange,
  onCoordinatesPairChange,
}) {
  const [isMapOpen, setIsMapOpen] = useState(false)
  const [geoSuccessText, setGeoSuccessText] = useState('')
  const [liveStatusText, setLiveStatusText] = useState('')

  const handleLocated = useCallback(
    ({ latitude: lat, longitude: lng, accuracy }) => {
      onCoordinatesPairChange(formatCoordinateValue(lat), formatCoordinateValue(lng))
      setGeoSuccessText(formatGeoSuccessMessage(accuracy))
      setLiveStatusText('')
      setIsMapOpen(true)
    },
    [onCoordinatesPairChange],
  )

  const { isLocating, errorMessage, accuracyMeters, locate, resetFeedback } = useDeviceGeolocation({
    onLocated: handleLocated,
  })

  const handleMapSelect = useCallback(
    (lat, lng) => {
      onCoordinatesPairChange(formatCoordinateValue(lat), formatCoordinateValue(lng))
      setLiveStatusText(RAFT_LOCATION_COPY.pinUpdatedAnnouncement)
    },
    [onCoordinatesPairChange],
  )

  const { containerRef, mapStatus, pinAtCenter, clearMapPin, retryLoadMap } = useRaftMapPicker({
    isOpen: isMapOpen,
    latitudeText: latitude,
    longitudeText: longitude,
    onSelectCoordinates: handleMapSelect,
  })

  const distanceWarning = useMemo(() => {
    const parsedLat = parseCoordinateInput(latitude)
    const parsedLng = parseCoordinateInput(longitude)
    if (!isValidCoordinatePair(parsedLat, parsedLng)) return ''
    const [centerLat, centerLng] = SONG_CAU_DEFAULT_VIEW.center
    const km = calculateDistanceKm(parsedLat, parsedLng, centerLat, centerLng)
    return km !== null && km > RAFT_LOCATION_CONFIG.DISTANCE_WARN_THRESHOLD_KM
      ? formatDistanceWarning(km)
      : ''
  }, [latitude, longitude])

  const lowAccuracyWarning =
    typeof accuracyMeters === 'number' &&
    accuracyMeters > RAFT_LOCATION_CONFIG.ACCURACY_WARN_THRESHOLD_M
      ? formatLowAccuracyWarning()
      : ''

  const hasAnyCoordinateText = latitude.trim() !== '' || longitude.trim() !== ''

  const handleClear = () => {
    clearMapPin()
    resetFeedback()
    setGeoSuccessText('')
    onCoordinatesPairChange('', '')
    setLiveStatusText(RAFT_LOCATION_COPY.clearedAnnouncement)
  }

  return (
    <div className="farm-privacy-box">
      <div className="farm-privacy-box__row">
        <span className="farm-field__label">Chế độ hiển thị vị trí</span>
        <StatusBadge
          label={LOCATION_PRIVACY_META.label}
          tone={LOCATION_PRIVACY_META.tone}
          icon={LOCATION_PRIVACY_META.icon}
        />
      </div>

      <div className="farm-notice farm-notice--mint">
        <Lock className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
        <span>
          Tọa độ chính xác luôn riêng tư, không công khai. Bạn có thể tự định vị, chọn trên bản đồ
          hoặc nhập đủ cả Vĩ độ và Kinh độ để tự quản lý.
        </span>
      </div>

      <div className="raft-location-toolbar">
        <button type="button" className="farm-btn farm-btn--secondary raft-location-btn" disabled={disabled || isLocating} onClick={locate}>
          <LocateFixed size={16} aria-hidden="true" focusable="false" />
          <span>{isLocating ? RAFT_LOCATION_COPY.locatingButton : RAFT_LOCATION_COPY.locateButton}</span>
        </button>

        <button
          type="button"
          className="farm-btn farm-btn--secondary raft-location-btn"
          disabled={disabled}
          aria-expanded={isMapOpen}
          aria-controls="raft-map-picker-panel"
          onClick={() => setIsMapOpen((open) => !open)}
        >
          <MapPin size={16} aria-hidden="true" focusable="false" />
          <span>{isMapOpen ? RAFT_LOCATION_COPY.hideMapButton : RAFT_LOCATION_COPY.openMapButton}</span>
        </button>

        <button type="button" className="farm-btn farm-btn--ghost raft-location-btn" disabled={disabled || !hasAnyCoordinateText} onClick={handleClear}>
          <Trash2 size={16} aria-hidden="true" focusable="false" />
          <span>{RAFT_LOCATION_COPY.clearButton}</span>
        </button>
      </div>

      <div className="raft-location-feedback" aria-live="polite" aria-atomic="false">
        {isLocating ? <span className="sr-only">{RAFT_LOCATION_COPY.locatingAnnouncement}</span> : null}
        {liveStatusText ? <span className="sr-only">{liveStatusText}</span> : null}
        {errorMessage ? (
          <div className="farm-notice farm-notice--danger" role="alert">
            <AlertCircle className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
            <span>{errorMessage}</span>
          </div>
        ) : null}
        {geoSuccessText ? (
          <div className="farm-notice farm-notice--mint">
            <LocateFixed className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
            <span>{geoSuccessText}</span>
          </div>
        ) : null}
        {lowAccuracyWarning ? (
          <div className="farm-notice farm-notice--warning">
            <AlertTriangle className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
            <span>{lowAccuracyWarning}</span>
          </div>
        ) : null}
        {distanceWarning ? (
          <div className="farm-notice farm-notice--warning">
            <AlertTriangle className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
            <span>{distanceWarning}</span>
          </div>
        ) : null}
      </div>

      {isMapOpen ? (
        <RaftMapCanvas
          containerRef={containerRef}
          mapStatus={mapStatus}
          disabled={disabled}
          onPinAtCenter={pinAtCenter}
          onRetry={retryLoadMap}
        />
      ) : null}

      <RaftCoordinateInputs
        latitude={latitude}
        longitude={longitude}
        latitudeError={latitudeError}
        longitudeError={longitudeError}
        disabled={disabled}
        onLatitudeChange={onLatitudeChange}
        onLongitudeChange={onLongitudeChange}
      />
    </div>
  )
}
