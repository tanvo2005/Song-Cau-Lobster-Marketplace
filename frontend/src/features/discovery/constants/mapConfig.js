/**
 * Cấu hình bản đồ nền OpenStreetMap và phân tách 3 lớp dữ liệu độc lập (Q8):
 * - Chức năng A (S3-06): lớp khu vực hành chính (areas) từ GET /api/v1/map/areas.
 * - Chức năng B (tương lai): lớp định vị người dùng (opt-in Geolocation API, không tự gửi backend).
 * - Chức năng C (tương lai): lớp vị trí bè nuôi (có phân quyền, hoàn toàn tách khỏi lớp khu vực).
 */

/**
 * Khung nhìn khởi tạo tổng quan vùng ven biển Sông Cầu (chỉ phục vụ hiển thị bản đồ nền OSM;
 * TUYỆT ĐỐI không dùng để tạo marker đại diện cho khu vực, hộ nuôi hay bè tôm).
 */
export const SONG_CAU_DEFAULT_VIEW = Object.freeze({
  center: Object.freeze([13.455, 109.223]),
  zoom: 11,
  selectedZoom: 13,
})

export const OSM_TILE_CONFIG = Object.freeze({
  url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
  attribution: '© OpenStreetMap contributors',
  maxZoom: 18,
})

export const MAP_LAYER_DOMAINS = Object.freeze({
  AREAS: 'areas',
  USER_LOCATION: 'user_location',
  RAFTS: 'rafts',
})

/**
 * Kiểm tra khu vực có cặp tọa độ tâm xác thực hợp lệ hay không.
 * @param {{ latitude?: unknown, longitude?: unknown } | null | undefined} area
 * @returns {boolean}
 */
export function hasVerifiedCoordinates(area) {
  return (
    typeof area?.latitude === 'number' &&
    Number.isFinite(area.latitude) &&
    area.latitude >= -90 &&
    area.latitude <= 90 &&
    typeof area?.longitude === 'number' &&
    Number.isFinite(area.longitude) &&
    area.longitude >= -180 &&
    area.longitude <= 180
  )
}
