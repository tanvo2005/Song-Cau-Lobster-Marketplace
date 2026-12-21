import { httpClient } from '../../../lib/httpClient'

export async function fetchAdminVerificationRequests({ status = 'pending', page = 1, perPage = 20 } = {}) {
  const params = new URLSearchParams()
  if (status) {
    params.set('status', status)
  }
  params.set('page', String(page))
  params.set('per_page', String(perPage))

  return httpClient.get(`/admin/verification-requests?${params.toString()}`)
}

export async function fetchAdminVerificationRequestDetail(requestId) {
  const response = await httpClient.get(`/admin/verification-requests/${encodeURIComponent(String(requestId))}`)
  return response?.data ?? response
}

export async function approveAdminVerificationRequest(requestId, reviewNote = null) {
  const trimmed = typeof reviewNote === 'string' ? reviewNote.trim() : ''
  return httpClient.post(`/admin/verification-requests/${encodeURIComponent(String(requestId))}/approve`, {
    review_note: trimmed !== '' ? trimmed : null,
  })
}

export async function rejectAdminVerificationRequest(requestId, reviewNote) {
  return httpClient.post(`/admin/verification-requests/${encodeURIComponent(String(requestId))}/reject`, {
    review_note: reviewNote.trim(),
  })
}

/**
 * Tải tài liệu xác minh từ disk private dạng Blob cho Admin (khớp VerificationDocumentController@download).
 * @param {number | string} documentId
 * @returns {Promise<Blob>}
 */
export async function downloadPrivateVerificationDocument(documentId) {
  return httpClient.getBlob(`/verification-documents/${encodeURIComponent(String(documentId))}/download`, {
    skipForbiddenHandler: true,
  })
}

export async function fetchAdminSupplyListings({ status = 'pending_review', page = 1, perPage = 20 } = {}) {
  const params = new URLSearchParams()
  if (status) {
    params.set('status', status)
  }
  params.set('page', String(page))
  params.set('per_page', String(perPage))

  return httpClient.get(`/admin/supply-listings?${params.toString()}`)
}

export async function fetchAdminSupplyListingDetail(listingId) {
  const response = await httpClient.get(`/admin/supply-listings/${encodeURIComponent(String(listingId))}`)
  return response?.data ?? response
}

export async function moderateAdminSupplyListing(listingId, action, reason = null) {
  const trimmed = typeof reason === 'string' ? reason.trim() : ''
  return httpClient.post(
    `/admin/supply-listings/${encodeURIComponent(String(listingId))}/${encodeURIComponent(String(action))}`,
    {
      reason: trimmed !== '' ? trimmed : null,
    },
  )
}

export async function fetchAdminRfqs({ status = '', code = '', dateFrom = '', dateTo = '', page = 1, perPage = 20 } = {}) {
  const params = new URLSearchParams()
  if (status) {
    params.set('status', status)
  }
  if (code.trim()) {
    params.set('code', code.trim())
  }
  if (dateFrom) {
    params.set('date_from', dateFrom)
  }
  if (dateTo) {
    params.set('date_to', dateTo)
  }
  params.set('page', String(page))
  params.set('per_page', String(perPage))

  return httpClient.get(`/admin/rfqs?${params.toString()}`)
}

export async function fetchAdminRfqDetail(rfqId) {
  const response = await httpClient.get(`/admin/rfqs/${encodeURIComponent(String(rfqId))}`)
  return response?.data ?? response
}

export async function fetchAdminStats() {
  const response = await httpClient.get('/admin/stats')
  return response?.data ?? response
}

export async function fetchAdminUsers({ q = '', role = '', status = '', page = 1, perPage = 20 } = {}) {
  const params = new URLSearchParams()
  if (q.trim()) params.set('q', q.trim())
  if (role) params.set('role', role)
  if (status) params.set('status', status)
  params.set('page', String(page))
  params.set('per_page', String(perPage))
  return httpClient.get(`/admin/users?${params.toString()}`)
}

export async function lockAdminUser(userId, lockedReason) {
  return httpClient.post(`/admin/users/${encodeURIComponent(String(userId))}/lock`, {
    locked_reason: lockedReason.trim(),
  })
}

export async function unlockAdminUser(userId) {
  return httpClient.post(`/admin/users/${encodeURIComponent(String(userId))}/unlock`, {})
}

export async function fetchAdminCatalog(resource) {
  const response = await httpClient.get(`/admin/${encodeURIComponent(String(resource))}`)
  return Array.isArray(response?.data) ? response.data : []
}

export async function createAdminCatalogItem(resource, payload) {
  return httpClient.post(`/admin/${encodeURIComponent(String(resource))}`, payload)
}

export async function updateAdminCatalogItem(resource, id, payload) {
  return httpClient.patch(
    `/admin/${encodeURIComponent(String(resource))}/${encodeURIComponent(String(id))}`,
    payload,
  )
}

export async function fetchAdminOrders({
  orderStatus = '',
  paymentStatus = '',
  settlementStatus = '',
  code = '',
  page = 1,
  perPage = 20,
} = {}) {
  const params = new URLSearchParams()
  if (orderStatus) params.set('order_status', orderStatus)
  if (paymentStatus) params.set('payment_status', paymentStatus)
  if (settlementStatus) params.set('settlement_status', settlementStatus)
  if (code.trim()) params.set('code', code.trim())
  params.set('page', String(page))
  params.set('per_page', String(perPage))
  return httpClient.get(`/admin/orders?${params.toString()}`)
}

export async function fetchAdminOrderDetail(orderId) {
  const response = await httpClient.get(`/admin/orders/${encodeURIComponent(String(orderId))}`)
  return response?.data ?? response
}
