import { useCallback, useEffect, useRef, useState } from 'react'
import { isValidCoordinatePair, parseCoordinateInput } from '../constants/raftLocationConfig'
import { mountRaftMapPicker } from '../lib/raftMapAdapter'

/**
 * Hook Chức năng C: quản lý vòng đời bản đồ Leaflet nạp động và đồng bộ 2 chiều với ô tọa độ.
 * @param {{
 *   isOpen: boolean,
 *   latitudeText: string,
 *   longitudeText: string,
 *   onSelectCoordinates: (latitude: number, longitude: number) => void,
 * }} params
 */
export function useRaftMapPicker({ isOpen, latitudeText, longitudeText, onSelectCoordinates }) {
  const containerRef = useRef(null)
  const adapterRef = useRef(null)
  const onSelectRef = useRef(onSelectCoordinates)
  const latestCoordsRef = useRef({ latitudeText, longitudeText })
  const lastMapEmitRef = useRef(null)
  const [mapStatus, setMapStatus] = useState('idle')
  const [reloadTick, setReloadTick] = useState(0)

  onSelectRef.current = onSelectCoordinates
  latestCoordsRef.current = { latitudeText, longitudeText }

  useEffect(() => {
    if (!isOpen) {
      setMapStatus('idle')
      return undefined
    }

    const container = containerRef.current
    if (!container) {
      return undefined
    }

    let active = true
    let resizeFrameId = null
    setMapStatus('loading')

    const initialLat = parseCoordinateInput(latestCoordsRef.current.latitudeText)
    const initialLng = parseCoordinateInput(latestCoordsRef.current.longitudeText)
    const initialPin = isValidCoordinatePair(initialLat, initialLng)
      ? { latitude: initialLat, longitude: initialLng }
      : null

    mountRaftMapPicker(container, {
      initialPin,
      onCoordinateChange: (lat, lng) => {
        if (!active) {
          return
        }
        lastMapEmitRef.current = { lat, lng }
        onSelectRef.current(lat, lng)
      },
    })
      .then((adapter) => {
        if (!active) {
          adapter.destroy()
          return
        }
        adapterRef.current = adapter
        setMapStatus('ready')
        if (typeof window !== 'undefined' && typeof window.requestAnimationFrame === 'function') {
          resizeFrameId = window.requestAnimationFrame(() => {
            adapterRef.current?.invalidateSize()
          })
        } else {
          adapter.invalidateSize()
        }
      })
      .catch(() => {
        if (active) {
          setMapStatus('error')
        }
      })

    return () => {
      active = false
      if (resizeFrameId !== null && typeof window !== 'undefined') {
        window.cancelAnimationFrame(resizeFrameId)
      }
      if (adapterRef.current) {
        adapterRef.current.destroy()
        adapterRef.current = null
      }
    }
  }, [isOpen, reloadTick])

  useEffect(() => {
    const adapter = adapterRef.current
    if (!isOpen || mapStatus !== 'ready' || !adapter) {
      return
    }

    const parsedLat = parseCoordinateInput(latitudeText)
    const parsedLng = parseCoordinateInput(longitudeText)

    if (parsedLat === null && parsedLng === null) {
      lastMapEmitRef.current = null
      adapter.clearPin()
      return
    }

    if (!isValidCoordinatePair(parsedLat, parsedLng)) {
      return
    }

    const lastEmit = lastMapEmitRef.current
    if (
      lastEmit &&
      Math.abs(lastEmit.lat - parsedLat) < 1e-7 &&
      Math.abs(lastEmit.lng - parsedLng) < 1e-7
    ) {
      lastMapEmitRef.current = null
      return
    }

    adapter.setPin(parsedLat, parsedLng, { pan: true })
  }, [isOpen, mapStatus, latitudeText, longitudeText])

  const pinAtCenter = useCallback(() => {
    const adapter = adapterRef.current
    if (!adapter) {
      return false
    }
    const center = adapter.getCenter()
    if (!isValidCoordinatePair(center?.latitude, center?.longitude)) {
      return false
    }
    lastMapEmitRef.current = { lat: center.latitude, lng: center.longitude }
    adapter.setPin(center.latitude, center.longitude, { pan: false })
    onSelectRef.current(center.latitude, center.longitude)
    return true
  }, [])

  const clearMapPin = useCallback(() => {
    lastMapEmitRef.current = null
    adapterRef.current?.clearPin()
  }, [])

  const retryLoadMap = useCallback(() => {
    setReloadTick((tick) => tick + 1)
  }, [])

  return {
    containerRef,
    mapStatus,
    pinAtCenter,
    clearMapPin,
    retryLoadMap,
  }
}
