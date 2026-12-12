let cachedLeaflet = null
let pendingLeafletPromise = null

/**
 * Nạp bất đồng bộ Leaflet và CSS đi kèm (dùng chung cho bản đồ khu vực và bản đồ chọn vị trí bè).
 * Giữ cache sau lần nạp thành công; xóa promise đang chờ nếu lỗi để hỗ trợ thử tải lại.
 * @returns {Promise<Record<string, any>>}
 */
export function loadLeaflet() {
  if (cachedLeaflet) {
    return Promise.resolve(cachedLeaflet)
  }

  if (!pendingLeafletPromise) {
    pendingLeafletPromise = Promise.all([
      import('leaflet'),
      import('leaflet/dist/leaflet.css'),
    ])
      .then(([leafletModule]) => {
        const leafletInstance = leafletModule?.default ?? leafletModule
        cachedLeaflet = leafletInstance
        return leafletInstance
      })
      .catch((error) => {
        pendingLeafletPromise = null
        throw error
      })
  }

  return pendingLeafletPromise
}

/**
 * Đặt lại bộ đệm nạp Leaflet (chỉ dùng trong kiểm thử đơn vị).
 */
export function resetLeafletLoaderCache() {
  cachedLeaflet = null
  pendingLeafletPromise = null
}
