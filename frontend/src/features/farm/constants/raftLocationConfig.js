const EARTH_RADIUS_KM = 6371.0088
const DEGREES_TO_RADIANS = Math.PI / 180
const DECIMAL_NUMBER_REGEX = /^[+-]?(?:\d+\.?\d*|\.\d+)$/

/**
 * Hằng số ngưỡng riêng cho công cụ chọn vị trí bè nuôi (không magic number).
 */
export const RAFT_LOCATION_CONFIG = Object.freeze({
  GEOLOCATION_TIMEOUT_MS: 15000,
  GEOLOCATION_MAX_AGE_MS: 0,
  ACCURACY_WARN_THRESHOLD_M: 100,
  DISTANCE_WARN_THRESHOLD_KM: 30,
  COORDINATE_PRECISION: 7,
  LATITUDE_MIN: -90,
  LATITUDE_MAX: 90,
  LONGITUDE_MIN: -180,
  LONGITUDE_MAX: 180,
  PICKER_PIN_ZOOM: 15,
})

/**
 * Chuẩn hóa chuỗi tọa độ (chấp nhận dấu phẩy thập phân kiểu Việt) thành số hoặc null/NaN.
 * @param {string | number | null | undefined} rawValue
 * @returns {number | null}
 */
export function parseCoordinateInput(rawValue) {
  if (rawValue === null || rawValue === undefined) {
    return null
  }
  const trimmed = String(rawValue).trim()
  if (trimmed === '') {
    return null
  }
  const normalized = trimmed.replace(',', '.')
  if (!DECIMAL_NUMBER_REGEX.test(normalized)) {
    return Number.NaN
  }
  return Number(normalized)
}

/**
 * Làm tròn tọa độ về tối đa N chữ số thập phân (khớp DECIMAL(10,7)).
 * @param {number} value
 * @param {number} [precision]
 * @returns {number}
 */
export function roundCoordinate(value, precision = RAFT_LOCATION_CONFIG.COORDINATE_PRECISION) {
  const factor = 10 ** precision
  return Math.round(value * factor) / factor
}

/**
 * Định dạng số tọa độ thành chuỗi gọn để đồng bộ lên ô nhập liệu.
 * @param {number} value
 * @returns {string}
 */
export function formatCoordinateValue(value) {
  const rounded = roundCoordinate(value)
  return String(rounded)
}

/**
 * Kiểm tra cặp (vĩ độ, kinh độ) có hợp lệ trong miền địa lý không.
 * @param {number | null} lat
 * @param {number | null} lng
 * @returns {boolean}
 */
export function isValidCoordinatePair(lat, lng) {
  return (
    typeof lat === 'number' &&
    typeof lng === 'number' &&
    Number.isFinite(lat) &&
    Number.isFinite(lng) &&
    lat >= RAFT_LOCATION_CONFIG.LATITUDE_MIN &&
    lat <= RAFT_LOCATION_CONFIG.LATITUDE_MAX &&
    lng >= RAFT_LOCATION_CONFIG.LONGITUDE_MIN &&
    lng <= RAFT_LOCATION_CONFIG.LONGITUDE_MAX
  )
}

/**
 * Tính khoảng cách đường chim bay (km) giữa hai điểm trên Trái Đất theo công thức Haversine.
 * @param {number} lat1
 * @param {number} lng1
 * @param {number} lat2
 * @param {number} lng2
 * @returns {number | null}
 */
export function calculateDistanceKm(lat1, lng1, lat2, lng2) {
  if (!isValidCoordinatePair(lat1, lng1) || !isValidCoordinatePair(lat2, lng2)) {
    return null
  }
  if (lat1 === lat2 && lng1 === lng2) {
    return 0
  }

  const dLat = (lat2 - lat1) * DEGREES_TO_RADIANS
  const dLng = (lng2 - lng1) * DEGREES_TO_RADIANS
  const radLat1 = lat1 * DEGREES_TO_RADIANS
  const radLat2 = lat2 * DEGREES_TO_RADIANS

  const sinHalfLat = Math.sin(dLat / 2)
  const sinHalfLng = Math.sin(dLng / 2)
  const haversine =
    sinHalfLat * sinHalfLat +
    Math.cos(radLat1) * Math.cos(radLat2) * sinHalfLng * sinHalfLng

  const clamped = Math.min(1, Math.max(0, haversine))
  const centralAngle = 2 * Math.atan2(Math.sqrt(clamped), Math.sqrt(1 - clamped))
  return EARTH_RADIUS_KM * centralAngle
}
