export const RAFT_LOCATION_COPY = Object.freeze({
  locateButton: 'Dùng vị trí hiện tại của tôi',
  locatingButton: 'Đang xác định vị trí...',
  locatingAnnouncement: 'Đang xác định vị trí hiện tại của thiết bị...',
  openMapButton: 'Chọn trên bản đồ',
  hideMapButton: 'Ẩn bản đồ',
  clearButton: 'Xóa vị trí',
  pinAtCenterButton: 'Đặt ghim ở tâm bản đồ',
  mapRegionLabel: 'Bản đồ chọn vị trí bè nuôi riêng tư',
  mapInstruction:
    'Bấm trực tiếp lên bản đồ hoặc kéo ghim để đặt vị trí bè. Dùng phím mũi tên di chuyển bản đồ rồi bấm "Đặt ghim ở tâm bản đồ" nếu thao tác bằng bàn phím.',
  mapLoading: 'Đang tải bản đồ OpenStreetMap...',
  mapError:
    'Không thể tải bản đồ lúc này. Bạn vẫn có thể nhập trực tiếp Vĩ độ và Kinh độ bên dưới.',
  mapRetry: 'Thử tải lại bản đồ',
  clearedAnnouncement: 'Đã xóa tọa độ vị trí bè nuôi.',
  pinUpdatedAnnouncement: 'Đã cập nhật tọa độ bè nuôi từ bản đồ.',
  deviceReminder:
    'Đây là vị trí thiết bị của bạn. Nếu bạn không đang ở bè, hãy kéo ghim tới đúng vị trí.',
  errors: Object.freeze({
    unsupported:
      'Trình duyệt này không hỗ trợ tự định vị. Bạn có thể chọn trực tiếp trên bản đồ hoặc nhập Vĩ độ và Kinh độ bên dưới.',
    insecureContext:
      'Trình duyệt chỉ cho phép tự định vị trên kết nối an toàn (HTTPS hoặc localhost). Bạn hãy chọn trên bản đồ hoặc nhập tọa độ thủ công.',
    permissionDenied:
      'Bạn chưa cấp quyền truy cập vị trí cho trình duyệt. Hãy bật lại quyền vị trí trong cài đặt trình duyệt hoặc chọn trực tiếp trên bản đồ.',
    positionUnavailable:
      'Hiện chưa xác định được vị trí thiết bị. Bạn hãy thử lại ở nơi thoáng sóng, hoặc chọn trên bản đồ / nhập tọa độ thủ công.',
    timeout:
      'Quá thời gian xác định vị trí (15 giây). Bạn có thể thử lại, chọn trên bản đồ hoặc nhập tọa độ thủ công.',
  }),
})

/**
 * Tạo câu thông báo khi lấy vị trí thiết bị thành công kèm sai số ±N m.
 * @param {number | null} accuracyMeters
 * @returns {string}
 */
export function formatGeoSuccessMessage(accuracyMeters) {
  if (typeof accuracyMeters === 'number' && Number.isFinite(accuracyMeters) && accuracyMeters >= 0) {
    const rounded = Math.round(accuracyMeters)
    return `Đã lấy vị trí thiết bị (sai số khoảng ±${rounded} m). ${RAFT_LOCATION_COPY.deviceReminder}`
  }
  return `Đã lấy vị trí thiết bị. ${RAFT_LOCATION_COPY.deviceReminder}`
}

/**
 * Tạo cảnh báo khi sai số định vị vượt ngưỡng cho phép.
 * @returns {string}
 */
export function formatLowAccuracyWarning() {
  return 'Độ chính xác định vị hiện chưa cao. Bạn nên kiểm tra và kéo ghim trên bản đồ tới đúng vị trí bè.'
}

/**
 * Tạo cảnh báo mềm (không chặn lưu) khi tọa độ cách xa tâm Sông Cầu.
 * @param {number} distanceKm
 * @returns {string}
 */
export function formatDistanceWarning(distanceKm) {
  const rounded = Math.round(distanceKm)
  return `Vị trí này cách khu vực Sông Cầu khoảng ${rounded} km. Bạn kiểm tra lại nhé.`
}
