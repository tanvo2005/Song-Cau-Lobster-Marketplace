import { httpClient } from '../../../lib/httpClient'

/**
 * Lấy danh sách loài tôm hùm đang hoạt động theo thứ tự sort_order.
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function fetchLobsterSpecies(options = {}) {
  const response = await httpClient.get('/lobster-species?per_page=100', {
    signal: options.signal,
    skipAuth: true,
  })
  return Array.isArray(response?.data) ? response.data : []
}

/**
 * Lấy danh sách phân hạng kích cỡ theo thứ tự sort_order.
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function fetchSizeGrades(options = {}) {
  const response = await httpClient.get('/size-grades?per_page=100', {
    signal: options.signal,
    skipAuth: true,
  })
  return Array.isArray(response?.data) ? response.data : []
}

/**
 * Lấy danh sách bè đang hoạt động của hộ nuôi (dùng cho select chọn bè trong form tin đăng).
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function fetchActiveOwnedRafts(options = {}) {
  const response = await httpClient.get('/farmer/rafts?status=active&per_page=100', {
    signal: options.signal,
  })
  return Array.isArray(response?.data) ? response.data : []
}

/**
 * Lấy danh sách tin đăng nguồn cung của hộ nuôi (phân trang, lọc status & species_id).
 * @param {{ status?: string, speciesId?: string, page?: number, perPage?: number, signal?: AbortSignal }} [options]
 */
export async function fetchOwnedSupplyListings(options = {}) {
  const params = new URLSearchParams()
  params.set('page', String(options.page ?? 1))
  params.set('per_page', String(options.perPage ?? 10))
  if (options.status) {
    params.set('status', options.status)
  }
  if (options.speciesId) {
    params.set('species_id', String(options.speciesId))
  }

  const response = await httpClient.get(`/farmer/supply-listings?${params.toString()}`, {
    signal: options.signal,
  })

  return {
    items: Array.isArray(response?.data) ? response.data : [],
    meta: response?.meta ?? {
      current_page: 1,
      last_page: 1,
      per_page: options.perPage ?? 10,
      total: 0,
    },
  }
}

/**
 * Lấy chi tiết một tin đăng nguồn cung của hộ nuôi.
 * @param {number | string} listingId
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function fetchOwnedSupplyListing(listingId, options = {}) {
  const response = await httpClient.get(`/farmer/supply-listings/${listingId}`, {
    signal: options.signal,
  })
  return response?.data ?? null
}

/**
 * Tạo tin đăng nguồn cung nháp mới (POST /api/v1/farmer/supply-listings).
 * @param {Record<string, unknown>} payload
 */
export async function createSupplyListing(payload) {
  const response = await httpClient.post('/farmer/supply-listings', payload)
  return {
    listing: response?.data ?? null,
    message: response?.message || 'Tạo tin nguồn cung nháp thành công.',
  }
}

/**
 * Cập nhật từng phần tin đăng nguồn cung (PATCH /api/v1/farmer/supply-listings/{id}).
 * @param {number | string} listingId
 * @param {Record<string, unknown>} payload
 */
export async function updateSupplyListing(listingId, payload) {
  const response = await httpClient.patch(`/farmer/supply-listings/${listingId}`, payload)
  return {
    listing: response?.data ?? null,
    message: response?.message || 'Cập nhật tin nguồn cung thành công.',
  }
}

/**
 * Xóa mềm tin nháp (DELETE /api/v1/farmer/supply-listings/{id}).
 * @param {number | string} listingId
 */
export async function deleteSupplyListing(listingId) {
  await httpClient.delete(`/farmer/supply-listings/${listingId}`)
  return { message: 'Đã xóa bản nháp tin nguồn cung.' }
}

/**
 * Cập nhật nhanh số lượng dự kiến / còn lại (PATCH /api/v1/farmer/supply-listings/{id}/quantity).
 * @param {number | string} listingId
 * @param {{ expected_quantity_kg?: string, available_quantity_kg?: string }} payload
 */
export async function updateSupplyListingQuantity(listingId, payload) {
  const response = await httpClient.patch(`/farmer/supply-listings/${listingId}/quantity`, payload)
  return {
    listing: response?.data ?? null,
    message: response?.message || 'Cập nhật số lượng thành công.',
  }
}

/**
 * Gửi duyệt tin nháp / bị từ chối (POST /api/v1/farmer/supply-listings/{id}/submit).
 * @param {number | string} listingId
 */
export async function submitSupplyListing(listingId) {
  const response = await httpClient.post(`/farmer/supply-listings/${listingId}/submit`)
  return {
    listing: response?.data ?? null,
    message: response?.message || 'Đã gửi tin đăng để quản trị viên duyệt.',
  }
}

/**
 * Đánh dấu tin đang mở sang tạm hết (POST /api/v1/farmer/supply-listings/{id}/mark-sold-out).
 * @param {number | string} listingId
 */
export async function markSupplyListingSoldOut(listingId) {
  const response = await httpClient.post(`/farmer/supply-listings/${listingId}/mark-sold-out`)
  return {
    listing: response?.data ?? null,
    message: response?.message || 'Đã đánh dấu tin tạm hết hàng.',
  }
}

/**
 * Mở bán lại tin đang tạm hết (POST /api/v1/farmer/supply-listings/{id}/reopen).
 * @param {number | string} listingId
 * @param {{ available_quantity_kg?: string }} [payload]
 */
export async function reopenSupplyListing(listingId, payload = {}) {
  const response = await httpClient.post(`/farmer/supply-listings/${listingId}/reopen`, payload)
  return {
    listing: response?.data ?? null,
    message: response?.message || 'Đã mở bán lại tin nguồn cung.',
  }
}

/**
 * Kết thúc tin đăng (POST /api/v1/farmer/supply-listings/{id}/close).
 * @param {number | string} listingId
 */
export async function closeSupplyListing(listingId) {
  const response = await httpClient.post(`/farmer/supply-listings/${listingId}/close`)
  return {
    listing: response?.data ?? null,
    message: response?.message || 'Đã kết thúc tin đăng nguồn cung.',
  }
}

/**
 * Tải lên 1..8 ảnh tin đăng nguồn cung (POST /api/v1/farmer/supply-listings/{id}/images).
 * @param {number | string} listingId
 * @param {File[]} files
 */
export async function uploadSupplyImages(listingId, files) {
  const formData = new FormData()
  for (const file of files) {
    formData.append('images[]', file)
  }

  const response = await httpClient.post(`/farmer/supply-listings/${listingId}/images`, formData)
  return {
    images: Array.isArray(response?.data) ? response.data : [],
    meta: response?.meta ?? null,
    message: response?.message || 'Tải ảnh tin đăng thành công.',
  }
}

/**
 * Cập nhật ảnh bìa hoặc thứ tự ảnh (PATCH /api/v1/farmer/supply-listings/{id}/images/{imageId}).
 * @param {number | string} listingId
 * @param {number | string} imageId
 * @param {{ is_cover?: boolean, sort_order?: number }} payload
 */
export async function updateSupplyImage(listingId, imageId, payload) {
  const response = await httpClient.patch(
    `/farmer/supply-listings/${listingId}/images/${imageId}`,
    payload,
  )
  return {
    image: response?.data ?? null,
    meta: response?.meta ?? null,
    message: response?.message || 'Cập nhật ảnh tin đăng thành công.',
  }
}

/**
 * Xóa một ảnh tin đăng (DELETE /api/v1/farmer/supply-listings/{id}/images/{imageId}).
 * @param {number | string} listingId
 * @param {number | string} imageId
 */
export async function deleteSupplyImage(listingId, imageId) {
  await httpClient.delete(`/farmer/supply-listings/${listingId}/images/${imageId}`)
  return { message: 'Đã xóa ảnh tin đăng.' }
}
