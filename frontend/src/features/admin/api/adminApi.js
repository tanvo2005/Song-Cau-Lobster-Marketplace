import { httpClient } from '../../../lib/httpClient'

export async function fetchAdminVerificationRequests({ status = 'pending', page = 1, perPage = 20 } = {}) {
  const params = new URLSearchParams()
  if (status) {
    params.set('status', status)
  }
  params.set('page', String(page))
  params.set('per_page', String(perPage))

  return httpClient.get(`/api/v1/admin/verification-requests?${params.toString()}`)
}

export async function fetchAdminVerificationRequestDetail(requestId) {
  const response = await httpClient.get(`/api/v1/admin/verification-requests/${requestId}`)
  return response?.data ?? response
}

export async function approveAdminVerificationRequest(requestId, reviewNote = null) {
  const trimmed = typeof reviewNote === 'string' ? reviewNote.trim() : ''
  return httpClient.post(`/api/v1/admin/verification-requests/${requestId}/approve`, {
    review_note: trimmed !== '' ? trimmed : null,
  })
}

export async function rejectAdminVerificationRequest(requestId, reviewNote) {
  return httpClient.post(`/api/v1/admin/verification-requests/${requestId}/reject`, {
    review_note: reviewNote.trim(),
  })
}

export async function downloadPrivateVerificationDocument(downloadUrl) {
  return httpClient.getBlob(downloadUrl, {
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

  return httpClient.get(`/api/v1/admin/supply-listings?${params.toString()}`)
}

export async function fetchAdminSupplyListingDetail(listingId) {
  const response = await httpClient.get(`/api/v1/admin/supply-listings/${listingId}`)
  return response?.data ?? response
}

export async function moderateAdminSupplyListing(listingId, action, reason = null) {
  const trimmed = typeof reason === 'string' ? reason.trim() : ''
  return httpClient.post(`/api/v1/admin/supply-listings/${listingId}/${action}`, {
    reason: trimmed !== '' ? trimmed : null,
  })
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

  return httpClient.get(`/api/v1/admin/rfqs?${params.toString()}`)
}

export async function fetchAdminRfqDetail(rfqId) {
  const response = await httpClient.get(`/api/v1/admin/rfqs/${rfqId}`)
  return response?.data ?? response
}
