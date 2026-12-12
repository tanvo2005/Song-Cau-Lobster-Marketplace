import { describe, expect, it } from 'vitest'
import {
  RAFT_LOCATION_CONFIG,
  calculateDistanceKm,
  formatCoordinateValue,
  parseCoordinateInput,
  roundCoordinate,
} from '../raftLocationConfig'
import { validateRaftForm } from '../farmConstants'

const AREAS_FIXTURE = [{ id: 1, name: 'Phường Xuân Đài' }]

describe('raftLocationConfig & Haversine distance', () => {
  it('defines named non-magic thresholds matching approved specification', () => {
    expect(RAFT_LOCATION_CONFIG.GEOLOCATION_TIMEOUT_MS).toBe(15000)
    expect(RAFT_LOCATION_CONFIG.ACCURACY_WARN_THRESHOLD_M).toBe(100)
    expect(RAFT_LOCATION_CONFIG.DISTANCE_WARN_THRESHOLD_KM).toBe(30)
    expect(RAFT_LOCATION_CONFIG.COORDINATE_PRECISION).toBe(7)
  })

  it('returns 0 km for identical coordinates', () => {
    expect(calculateDistanceKm(13.455, 109.223, 13.455, 109.223)).toBe(0)
  })

  it('calculates known distances accurately via Haversine formula', () => {
    // 1 độ vĩ độ dọc cùng kinh tuyến xấp xỉ 111.195 km
    const oneDegreeLatKm = calculateDistanceKm(13.0, 109.223, 14.0, 109.223)
    expect(oneDegreeLatKm).toBeGreaterThan(111.0)
    expect(oneDegreeLatKm).toBeLessThan(111.4)

    // Sông Cầu (13.455, 109.223) -> Quy Nhơn (13.782, 109.219) khoảng ~36.4 km (> 30 km)
    const songCauToQuyNhonKm = calculateDistanceKm(13.455, 109.223, 13.782, 109.219)
    expect(songCauToQuyNhonKm).toBeGreaterThan(35)
    expect(songCauToQuyNhonKm).toBeLessThan(38)

    // Sông Cầu -> trung tâm TP.HCM khoảng ~390–415 km
    const songCauToHcmKm = calculateDistanceKm(13.455, 109.223, 10.7769, 106.7009)
    expect(songCauToHcmKm).toBeGreaterThan(390)
    expect(songCauToHcmKm).toBeLessThan(420)
  })

  it('handles boundary cases (poles, antipodal points, and invalid non-finite inputs)', () => {
    // Hai cực Bắc - Nam cách nhau xấp xỉ nửa chu vi Trái Đất (~20.015 km)
    const poleToPoleKm = calculateDistanceKm(90, 0, -90, 0)
    expect(poleToPoleKm).toBeGreaterThan(20000)
    expect(poleToPoleKm).toBeLessThan(20030)

    // Qua đường đổi ngày quốc tế (±180°)
    const antimeridianKm = calculateDistanceKm(0, 179.5, 0, -179.5)
    expect(antimeridianKm).toBeGreaterThan(110)
    expect(antimeridianKm).toBeLessThan(112)

    expect(calculateDistanceKm(Number.NaN, 109.223, 13.455, 109.223)).toBeNull()
    expect(calculateDistanceKm(13.455, Number.POSITIVE_INFINITY, 13.455, 109.223)).toBeNull()
  })

  it('parses Vietnamese decimal comma, rounds to max 7 decimals, and validates raft coordinate pair', () => {
    expect(parseCoordinateInput('13,451234567')).toBeCloseTo(13.451234567, 9)
    expect(parseCoordinateInput('  109.22345  ')).toBe(109.22345)
    expect(parseCoordinateInput('')).toBeNull()
    expect(parseCoordinateInput('13,45,12')).toBeNaN()
    expect(parseCoordinateInput('abc')).toBeNaN()

    expect(roundCoordinate(13.45123456789)).toBe(13.4512346)
    expect(formatCoordinateValue(13.45123456789)).toBe('13.4512346')
    expect(formatCoordinateValue(13.45)).toBe('13.45')

    const validComma = validateRaftForm(
      {
        code: 'BE-10',
        name: 'Bè số 10',
        area_id: '1',
        latitude: '13,451234567',
        longitude: '109,223456789',
        note: '',
      },
      AREAS_FIXTURE,
    )
    expect(validComma.isValid).toBe(true)
    expect(validComma.payload.latitude).toBe(13.4512346)
    expect(validComma.payload.longitude).toBe(109.2234568)

    const halfPair = validateRaftForm(
      {
        code: 'BE-10',
        name: '',
        area_id: '1',
        latitude: '13,45',
        longitude: '',
        note: '',
      },
      AREAS_FIXTURE,
    )
    expect(halfPair.isValid).toBe(false)
    expect(halfPair.errors.longitude).toBeTruthy()
  })
})
