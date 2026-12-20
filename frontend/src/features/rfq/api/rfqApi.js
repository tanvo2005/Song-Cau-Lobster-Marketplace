import { httpClient } from '../../../lib/httpClient'

function buildQuery(params = {}) {
  const search = new URLSearchParams()
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && String(value).trim() !== '') {
      search.set(key, String(value).trim())
    }
  })
  const query = search.toString()
  return query ? `?${query}` : ''
}

export async function createRfq(payload) {
  const response = await httpClient.post('/rfqs', payload)
  return response
}

export async function fetchRfqs(params = {}, options = {}) {
  const response = await httpClient.get(`/rfqs${buildQuery(params)}`, options)
  return {
    items: Array.isArray(response?.data) ? response.data : [],
    meta: response?.meta || { current_page: 1, last_page: 1, per_page: 20, total: 0 },
  }
}

export async function fetchRfqDetail(id, options = {}) {
  const response = await httpClient.get(`/rfqs/${encodeURIComponent(String(id))}`, options)
  return response?.data || null
}

export async function fetchRfqPartnerContact(id) {
  const response = await httpClient.get(`/rfqs/${encodeURIComponent(String(id))}/contact`)
  return response?.data || null
}

export async function submitInitialQuotation(rfqId, payload) {
  const response = await httpClient.post(`/rfqs/${encodeURIComponent(String(rfqId))}/quotations`, payload)
  return response
}

export async function counterQuotation(quotationId, payload) {
  const response = await httpClient.post(`/quotations/${encodeURIComponent(String(quotationId))}/counter`, payload)
  return response
}

export async function rejectQuotation(quotationId, reason) {
  const response = await httpClient.post(`/quotations/${encodeURIComponent(String(quotationId))}/reject`, { reason })
  return response
}

export async function confirmQuotation(quotationId) {
  const response = await httpClient.post(`/quotations/${encodeURIComponent(String(quotationId))}/confirm`, {})
  return response
}

export async function rejectRfq(rfqId, reason) {
  const response = await httpClient.post(`/rfqs/${encodeURIComponent(String(rfqId))}/reject`, { reason })
  return response
}

export async function cancelRfq(rfqId, reason) {
  const payload = reason && String(reason).trim() ? { reason: String(reason).trim() } : {}
  const response = await httpClient.post(`/rfqs/${encodeURIComponent(String(rfqId))}/cancel`, payload)
  return response
}
