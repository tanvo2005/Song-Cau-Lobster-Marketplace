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

export async function createOrderFromRfq(rfqId) {
  return httpClient.post('/orders', { rfq_id: Number(rfqId) })
}

export async function fetchOrders(params = {}, options = {}) {
  const response = await httpClient.get(`/orders${buildQuery(params)}`, options)
  return {
    items: Array.isArray(response?.data) ? response.data : [],
    meta: response?.meta || { current_page: 1, last_page: 1, per_page: 20, total: 0 },
  }
}

export async function fetchOrderDetail(id, options = {}) {
  const response = await httpClient.get(`/orders/${encodeURIComponent(String(id))}`, options)
  return response?.data || null
}

export async function confirmOrder(id) {
  return httpClient.post(`/orders/${encodeURIComponent(String(id))}/confirm`, {})
}

export async function startOrder(id) {
  return httpClient.post(`/orders/${encodeURIComponent(String(id))}/start`, {})
}

export async function deliverOrder(id) {
  return httpClient.post(`/orders/${encodeURIComponent(String(id))}/deliver`, {})
}

export async function completeOrder(id) {
  return httpClient.post(`/orders/${encodeURIComponent(String(id))}/complete`, {})
}

export async function cancelOrder(id, reason) {
  return httpClient.post(`/orders/${encodeURIComponent(String(id))}/cancel`, { reason })
}

export async function fetchOrderSettlement(id) {
  const response = await httpClient.get(`/orders/${encodeURIComponent(String(id))}/settlement`)
  return response?.data || null
}

export async function upsertOrderSettlement(id, payload) {
  return httpClient.put(`/orders/${encodeURIComponent(String(id))}/settlement`, payload)
}

export async function confirmOrderSettlement(id, note = null) {
  return httpClient.post(`/orders/${encodeURIComponent(String(id))}/settlement/confirm`, note ? { note } : {})
}

export async function disputeOrderSettlement(id, note) {
  return httpClient.post(`/orders/${encodeURIComponent(String(id))}/settlement/dispute`, { note })
}

export async function fetchOrderSettlementRevisions(id) {
  const response = await httpClient.get(`/orders/${encodeURIComponent(String(id))}/settlement/revisions`)
  return Array.isArray(response?.data) ? response.data : []
}

export async function fetchOrderPayments(id) {
  const response = await httpClient.get(`/orders/${encodeURIComponent(String(id))}/payments`)
  return {
    items: Array.isArray(response?.data) ? response.data : [],
    summary: response?.summary || null,
  }
}

export async function declareOrderPayment(id, payload) {
  return httpClient.post(`/orders/${encodeURIComponent(String(id))}/payments`, payload)
}

export async function confirmOrderPayment(orderId, paymentId) {
  return httpClient.post(
    `/orders/${encodeURIComponent(String(orderId))}/payments/${encodeURIComponent(String(paymentId))}/confirm`,
    {},
  )
}

export async function disputeOrderPayment(orderId, paymentId, note) {
  return httpClient.post(
    `/orders/${encodeURIComponent(String(orderId))}/payments/${encodeURIComponent(String(paymentId))}/dispute`,
    { note },
  )
}

export async function fetchOrderEvents(id, dimension = '') {
  const response = await httpClient.get(
    `/orders/${encodeURIComponent(String(id))}/events${buildQuery({ dimension })}`,
  )
  return Array.isArray(response?.data) ? response.data : []
}
