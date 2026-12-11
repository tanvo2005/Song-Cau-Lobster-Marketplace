import { httpClient } from '../../../lib/httpClient'

/**
 * Lấy danh sách khu vực Sông Cầu đang hoạt động theo đúng thứ tự sort_order.
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<Array<Record<string, unknown>>>}
 */
export async function fetchAreas(options = {}) {
  const response = await httpClient.get('/areas?per_page=100', {
    signal: options.signal,
    skipAuth: true,
  })
  return Array.isArray(response?.data) ? response.data : []
}

/**
 * Lấy hồ sơ hộ nuôi của tài khoản FARMER đang đăng nhập.
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<Record<string, unknown> | null>}
 */
export async function fetchOwnedFarm(options = {}) {
  const response = await httpClient.get('/farmer/farm', {
    signal: options.signal,
  })
  return response?.data ?? null
}

/**
 * Khai báo hồ sơ hộ nuôi lần đầu (POST /api/v1/farmer/farm).
 * @param {Record<string, unknown>} payload
 * @returns {Promise<{ farm: Record<string, unknown> | null, message: string }>}
 */
export async function createFarm(payload) {
  const response = await httpClient.post('/farmer/farm', payload)
  return {
    farm: response?.data ?? null,
    message: response?.message || 'Khai báo hồ sơ hộ nuôi thành công.',
  }
}

/**
 * Cập nhật từng phần hồ sơ hộ nuôi (PATCH /api/v1/farmer/farm).
 * @param {Record<string, unknown>} payload
 * @returns {Promise<{ farm: Record<string, unknown> | null, message: string }>}
 */
export async function updateFarm(payload) {
  const response = await httpClient.patch('/farmer/farm', payload)
  return {
    farm: response?.data ?? null,
    message: response?.message || 'Cập nhật hồ sơ hộ nuôi thành công.',
  }
}

/**
 * Lấy danh sách bè nuôi của hộ nuôi hiện tại (có lọc và phân trang).
 * @param {{ status?: string, areaId?: string, page?: number, perPage?: number, signal?: AbortSignal }} [options]
 * @returns {Promise<{ items: Array<Record<string, unknown>>, meta: Record<string, number> }>}
 */
export async function fetchOwnedRafts(options = {}) {
  const params = new URLSearchParams()
  params.set('page', String(options.page ?? 1))
  params.set('per_page', String(options.perPage ?? 10))

  if (options.status) {
    params.set('status', options.status)
  }
  if (options.areaId) {
    params.set('area_id', String(options.areaId))
  }

  const response = await httpClient.get(`/farmer/rafts?${params.toString()}`, {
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
 * Thêm bè nuôi mới (POST /api/v1/farmer/rafts).
 * @param {Record<string, unknown>} payload
 * @returns {Promise<{ raft: Record<string, unknown> | null, message: string }>}
 */
export async function createRaft(payload) {
  const response = await httpClient.post('/farmer/rafts', payload)
  return {
    raft: response?.data ?? null,
    message: response?.message || 'Thêm bè nuôi thành công.',
  }
}

/**
 * Cập nhật thông tin bè nuôi (PATCH /api/v1/farmer/rafts/{id}).
 * @param {number} raftId
 * @param {Record<string, unknown>} payload
 * @returns {Promise<{ raft: Record<string, unknown> | null, message: string }>}
 */
export async function updateRaft(raftId, payload) {
  const response = await httpClient.patch(`/farmer/rafts/${raftId}`, payload)
  return {
    raft: response?.data ?? null,
    message: response?.message || 'Cập nhật bè nuôi thành công.',
  }
}

/**
 * Ngừng sử dụng bè nuôi (POST /api/v1/farmer/rafts/{id}/deactivate).
 * @param {number} raftId
 * @returns {Promise<{ raft: Record<string, unknown> | null, message: string }>}
 */
export async function deactivateRaft(raftId) {
  const response = await httpClient.post(`/farmer/rafts/${raftId}/deactivate`)
  return {
    raft: response?.data ?? null,
    message: response?.message || 'Đã ngừng sử dụng bè nuôi.',
  }
}

/**
 * Kích hoạt lại bè nuôi (POST /api/v1/farmer/rafts/{id}/activate).
 * @param {number} raftId
 * @returns {Promise<{ raft: Record<string, unknown> | null, message: string }>}
 */
export async function activateRaft(raftId) {
  const response = await httpClient.post(`/farmer/rafts/${raftId}/activate`)
  return {
    raft: response?.data ?? null,
    message: response?.message || 'Đã kích hoạt lại bè nuôi.',
  }
}
