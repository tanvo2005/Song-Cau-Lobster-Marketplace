import { httpClient } from '../../../lib/httpClient'

/**
 * Lấy trạng thái xác minh hộ nuôi, hồ sơ mới nhất và lịch sử phân trang (data.history).
 * @param {{ page?: number, perPage?: number, signal?: AbortSignal }} [options]
 * @returns {Promise<{ verification_status: string, verified_at: string | null, latest_request: Record<string, unknown> | null, history: { data: Array<Record<string, unknown>>, meta: { current_page: number, last_page: number, per_page: number, total: number } } }>}
 */
export async function fetchVerificationOverview(options = {}) {
  const params = new URLSearchParams()
  if (options.page && options.page > 1) {
    params.set('page', String(options.page))
  }
  if (options.perPage) {
    params.set('per_page', String(options.perPage))
  }

  const query = params.toString()
  const path = query ? `/farmer/verification?${query}` : '/farmer/verification'
  const response = await httpClient.get(path, { signal: options.signal })
  const data = response && typeof response === 'object' ? response.data : null

  const rawHistory = data?.history ?? {
    data: [],
    meta: { current_page: 1, last_page: 1, per_page: options.perPage ?? 20, total: 0 },
  }

  return {
    verification_status: data?.verification_status || 'unsubmitted',
    verified_at: data?.verified_at ?? null,
    latest_request: data?.latest_request ?? null,
    history: {
      data: Array.isArray(rawHistory.data) ? rawHistory.data : [],
      meta: {
        current_page: Number(rawHistory.meta?.current_page ?? 1),
        last_page: Number(rawHistory.meta?.last_page ?? 1),
        per_page: Number(rawHistory.meta?.per_page ?? 20),
        total: Number(rawHistory.meta?.total ?? 0),
      },
    },
  }
}

/**
 * Gửi hồ sơ xác minh hộ nuôi qua multipart/form-data (documents[] + doc_types[]).
 * @param {Array<{ file: File, docType: string }>} items
 * @returns {Promise<{ request: Record<string, unknown> | null, message: string }>}
 */
export async function submitVerificationRequest(items) {
  const formData = new FormData()
  for (const item of items) {
    formData.append('documents[]', item.file)
    formData.append('doc_types[]', item.docType)
  }

  const response = await httpClient.post('/farmer/verification-requests', formData)
  return {
    request: response?.data ?? null,
    message: response?.message || 'Gửi hồ sơ xác minh thành công.',
  }
}

/**
 * Tải tài liệu xác minh từ disk private dạng Blob qua httpClient (không điều hướng toàn cục khi 403).
 * @param {number} documentId
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<Blob>}
 */
export function downloadVerificationDocument(documentId, options = {}) {
  return httpClient.getBlob(`/verification-documents/${documentId}/download`, {
    signal: options.signal,
    skipForbiddenHandler: true,
  })
}
