import { useCallback, useEffect, useRef, useState } from 'react'
import { RAFT_LOCATION_CONFIG } from '../constants/raftLocationConfig'
import { RAFT_LOCATION_COPY } from '../constants/raftLocationCopy'

const GEO_ERROR_CODES = Object.freeze({
  PERMISSION_DENIED: 1,
  POSITION_UNAVAILABLE: 2,
  TIMEOUT: 3,
})

function mapGeoErrorMessage(error) {
  switch (error?.code) {
    case GEO_ERROR_CODES.PERMISSION_DENIED:
      return RAFT_LOCATION_COPY.errors.permissionDenied
    case GEO_ERROR_CODES.TIMEOUT:
      return RAFT_LOCATION_COPY.errors.timeout
    case GEO_ERROR_CODES.POSITION_UNAVAILABLE:
    default:
      return RAFT_LOCATION_COPY.errors.positionUnavailable
  }
}

/**
 * Hook Chức năng B: định vị thiết bị theo yêu cầu tường minh (opt-in khi bấm nút).
 * Không tự chạy khi mở form và không gửi tọa độ ra bất kỳ dịch vụ bên thứ ba nào.
 * @param {{ onLocated?: (result: { latitude: number, longitude: number, accuracy: number | null }) => void }} [options]
 */
export function useDeviceGeolocation({ onLocated } = {}) {
  const [isLocating, setIsLocating] = useState(false)
  const [errorMessage, setErrorMessage] = useState('')
  const [accuracyMeters, setAccuracyMeters] = useState(null)
  const mountedRef = useRef(true)
  const requestIdRef = useRef(0)

  useEffect(() => {
    mountedRef.current = true
    return () => {
      mountedRef.current = false
      requestIdRef.current += 1
    }
  }, [])

  const resetFeedback = useCallback(() => {
    requestIdRef.current += 1
    setIsLocating(false)
    setErrorMessage('')
    setAccuracyMeters(null)
  }, [])

  const locate = useCallback(() => {
    if (isLocating) {
      return
    }

    if (typeof window !== 'undefined' && window.isSecureContext === false) {
      setErrorMessage(RAFT_LOCATION_COPY.errors.insecureContext)
      setAccuracyMeters(null)
      return
    }

    const geolocation = typeof navigator !== 'undefined' ? navigator.geolocation : undefined
    if (!geolocation || typeof geolocation.getCurrentPosition !== 'function') {
      setErrorMessage(RAFT_LOCATION_COPY.errors.unsupported)
      setAccuracyMeters(null)
      return
    }

    const currentRequestId = requestIdRef.current + 1
    requestIdRef.current = currentRequestId
    setIsLocating(true)
    setErrorMessage('')
    setAccuracyMeters(null)

    geolocation.getCurrentPosition(
      (position) => {
        if (!mountedRef.current || requestIdRef.current !== currentRequestId) {
          return
        }
        const latitude = position?.coords?.latitude
        const longitude = position?.coords?.longitude
        const accuracy =
          typeof position?.coords?.accuracy === 'number' &&
          Number.isFinite(position.coords.accuracy)
            ? position.coords.accuracy
            : null

        setIsLocating(false)
        if (typeof latitude !== 'number' || typeof longitude !== 'number') {
          setErrorMessage(RAFT_LOCATION_COPY.errors.positionUnavailable)
          return
        }

        setAccuracyMeters(accuracy)
        if (typeof onLocated === 'function') {
          onLocated({ latitude, longitude, accuracy })
        }
      },
      (error) => {
        if (!mountedRef.current || requestIdRef.current !== currentRequestId) {
          return
        }
        setIsLocating(false)
        setAccuracyMeters(null)
        setErrorMessage(mapGeoErrorMessage(error))
      },
      {
        enableHighAccuracy: true,
        timeout: RAFT_LOCATION_CONFIG.GEOLOCATION_TIMEOUT_MS,
        maximumAge: RAFT_LOCATION_CONFIG.GEOLOCATION_MAX_AGE_MS,
      },
    )
  }, [isLocating, onLocated])

  return {
    isLocating,
    errorMessage,
    accuracyMeters,
    locate,
    resetFeedback,
  }
}
