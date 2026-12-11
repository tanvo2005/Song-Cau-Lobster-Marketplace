import { describe, expect, it, vi } from 'vitest'
import { AUTH_MESSAGES } from '../../constants/auth'
import { ApiError, createHttpClient, resolveApiBaseUrl } from '../httpClient'

describe('httpClient', () => {
  it('resolves base URL from env without trailing slash', () => {
    expect(resolveApiBaseUrl('http://localhost:8000/api/v1/')).toBe('http://localhost:8000/api/v1')
    expect(resolveApiBaseUrl('')).toBe('http://localhost:8000/api/v1')
  })

  it('sends JSON headers and bearer token when present', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ data: { ok: true }, message: 'Thành công.' }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }),
    )

    const client = createHttpClient({
      baseUrl: 'https://api.sclobster.test/api/v1/',
      getToken: () => 'bearer-123',
      fetchImpl: fetchMock,
    })

    const result = await client.patch('/me', { full_name: 'Nguyễn Văn A' })

    expect(result).toEqual({ data: { ok: true }, message: 'Thành công.' })
    expect(fetchMock).toHaveBeenCalledTimes(1)
    const [url, options] = fetchMock.mock.calls[0]
    expect(url).toBe('https://api.sclobster.test/api/v1/me')
    expect(options.method).toBe('PATCH')
    expect(options.headers.Accept).toBe('application/json')
    expect(options.headers['Content-Type']).toBe('application/json')
    expect(options.headers.Authorization).toBe('Bearer bearer-123')
    expect(options.body).toBe(JSON.stringify({ full_name: 'Nguyễn Văn A' }))
  })

  it('omits Content-Type for FormData payloads', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ data: { uploaded: true } }), { status: 201 }),
    )
    const client = createHttpClient({
      baseUrl: 'http://localhost:8000/api/v1',
      getToken: () => null,
      fetchImpl: fetchMock,
    })
    const formData = new FormData()
    formData.append('file', 'sample')

    await client.post('/uploads', formData)

    const [, options] = fetchMock.mock.calls[0]
    expect(options.headers['Content-Type']).toBeUndefined()
    expect(options.headers.Authorization).toBeUndefined()
    expect(options.body).toBe(formData)
  })

  it('normalizes 422 validation errors into ApiError', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(
        JSON.stringify({
          message: 'Dữ liệu không hợp lệ.',
          errors: { email: ['Email đã tồn tại.'] },
        }),
        { status: 422 },
      ),
    )
    const client = createHttpClient({
      baseUrl: 'http://localhost:8000/api/v1',
      fetchImpl: fetchMock,
    })

    await expect(client.post('/auth/register', {})).rejects.toMatchObject({
      name: 'ApiError',
      status: 422,
      message: 'Dữ liệu không hợp lệ.',
      errors: { email: ['Email đã tồn tại.'] },
    })
  })

  it('invokes centralized onUnauthorized handler on 401 without exposing token', async () => {
    const onUnauthorized = vi.fn()
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ message: 'Bạn chưa đăng nhập.' }), { status: 401 }),
    )
    const client = createHttpClient({
      baseUrl: 'http://localhost:8000/api/v1',
      getToken: () => 'secret-token-should-not-leak',
      fetchImpl: fetchMock,
      onUnauthorized,
    })

    let caughtError
    try {
      await client.get('/me')
    } catch (error) {
      caughtError = error
    }

    expect(caughtError).toBeInstanceOf(ApiError)
    expect(caughtError.status).toBe(401)
    expect(caughtError.message).toBe('Bạn chưa đăng nhập.')
    expect(caughtError.message).not.toContain('secret-token-should-not-leak')
    expect(onUnauthorized).toHaveBeenCalledTimes(1)
    expect(onUnauthorized).toHaveBeenCalledWith(caughtError, expect.objectContaining({ path: '/me' }))
  })

  it('can suppress centralized onUnauthorized handler for silent bootstrap checks', async () => {
    const onUnauthorized = vi.fn()
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ message: 'Bạn chưa đăng nhập.' }), { status: 401 }),
    )
    const client = createHttpClient({
      baseUrl: 'http://localhost:8000/api/v1',
      getToken: () => 'expired-token',
      fetchImpl: fetchMock,
      onUnauthorized,
    })

    await expect(client.get('/me', { skipUnauthorizedHandler: true })).rejects.toMatchObject({
      status: 401,
    })
    expect(onUnauthorized).not.toHaveBeenCalled()
  })

  it('invokes centralized onForbidden handler on 403 with Vietnamese fallback', async () => {
    const onForbidden = vi.fn()
    const fetchMock = vi.fn().mockResolvedValue(new Response('', { status: 403 }))
    const client = createHttpClient({
      baseUrl: 'http://localhost:8000/api/v1',
      fetchImpl: fetchMock,
      onForbidden,
    })

    await expect(client.get('/admin/stats')).rejects.toMatchObject({
      status: 403,
      message: AUTH_MESSAGES.forbidden,
    })
    expect(onForbidden).toHaveBeenCalledTimes(1)
  })

  it('returns a friendly Vietnamese message when network fails', async () => {
    const fetchMock = vi.fn().mockRejectedValue(new TypeError('Failed to fetch'))
    const client = createHttpClient({
      baseUrl: 'http://localhost:8000/api/v1',
      fetchImpl: fetchMock,
    })

    await expect(client.get('/me')).rejects.toMatchObject({
      status: 0,
      message: AUTH_MESSAGES.networkError,
    })
  })

  it('sends authenticated multipart FormData without forcing Content-Type: application/json', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ data: { id: 12 }, message: 'Gửi hồ sơ xác minh thành công.' }), {
        status: 201,
        headers: { 'Content-Type': 'application/json' },
      }),
    )
    const client = createHttpClient({
      baseUrl: 'http://localhost:8000/api/v1',
      getToken: () => 'farmer-token-99',
      fetchImpl: fetchMock,
    })

    const formData = new FormData()
    formData.append('documents[]', new File(['png-bytes'], 'cccd.png', { type: 'image/png' }))
    formData.append('doc_types[]', 'id_card')

    const result = await client.post('/farmer/verification-requests', formData)

    expect(result).toEqual({ data: { id: 12 }, message: 'Gửi hồ sơ xác minh thành công.' })
    const [url, options] = fetchMock.mock.calls[0]
    expect(url).toBe('http://localhost:8000/api/v1/farmer/verification-requests')
    expect(options.method).toBe('POST')
    expect(options.headers.Authorization).toBe('Bearer farmer-token-99')
    expect(options.headers.Accept).toBe('application/json')
    expect(options.headers['Content-Type']).toBeUndefined()
    expect(options.body).toBe(formData)
  })

  it.each([
    ['JPG', 'image/jpeg', 'fake-jpg-binary'],
    ['PNG', 'image/png', 'fake-png-binary'],
    ['PDF', 'application/pdf', '%PDF-1.4 sample'],
  ])('downloads %s binary Blob via getBlob with Authorization and Accept headers', async (_label, mimeType, bytes) => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(new TextEncoder().encode(bytes), {
        status: 200,
        headers: {
          'Content-Type': mimeType,
          'X-Content-Type-Options': 'nosniff',
          'Cache-Control': 'private, no-store',
        },
      }),
    )
    const client = createHttpClient({
      baseUrl: 'http://localhost:8000/api/v1',
      getToken: () => 'farmer-token-blob',
      fetchImpl: fetchMock,
    })

    const blob = await client.getBlob('/verification-documents/5/download')

    expect(blob).toBeInstanceOf(Blob)
    expect(blob.size).toBe(bytes.length)
    expect(blob.type).toBe(mimeType)
    const [url, options] = fetchMock.mock.calls[0]
    expect(url).toBe('http://localhost:8000/api/v1/verification-documents/5/download')
    expect(options.method).toBe('GET')
    expect(options.headers.Authorization).toBe('Bearer farmer-token-blob')
    expect(options.headers.Accept).toBe('*/*')
  })

  it.each([
    [403, 'Bạn không có quyền tải tài liệu này.'],
    [404, 'Không tìm thấy tài liệu xác minh.'],
  ])('reads JSON error into ApiError when getBlob fails with %i', async (status, message) => {
    const onForbidden = vi.fn()
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ message }), {
        status,
        headers: { 'Content-Type': 'application/json' },
      }),
    )
    const client = createHttpClient({
      baseUrl: 'http://localhost:8000/api/v1',
      getToken: () => 'farmer-token',
      fetchImpl: fetchMock,
      onForbidden,
    })

    await expect(client.getBlob('/verification-documents/99/download')).rejects.toMatchObject({
      name: 'ApiError',
      status,
      message,
    })

    if (status === 403) {
      expect(onForbidden).toHaveBeenCalledTimes(1)
    } else {
      expect(onForbidden).not.toHaveBeenCalled()
    }
  })

  it('suppresses centralized onForbidden handler on getBlob 403 when skipForbiddenHandler is true', async () => {
    const onForbidden = vi.fn()
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ message: 'Không có quyền truy cập tài liệu này.' }), {
        status: 403,
        headers: { 'Content-Type': 'application/json' },
      }),
    )
    const client = createHttpClient({
      baseUrl: 'http://localhost:8000/api/v1',
      getToken: () => 'farmer-token',
      fetchImpl: fetchMock,
      onForbidden,
    })

    await expect(
      client.getBlob('/verification-documents/99/download', { skipForbiddenHandler: true }),
    ).rejects.toMatchObject({
      name: 'ApiError',
      status: 403,
      message: 'Không có quyền truy cập tài liệu này.',
    })

    expect(onForbidden).not.toHaveBeenCalled()
  })

  it('invokes centralized onUnauthorized handler when getBlob fails with 401', async () => {
    const onUnauthorized = vi.fn()
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(JSON.stringify({ message: 'Phiên đăng nhập đã hết hạn.' }), {
        status: 401,
        headers: { 'Content-Type': 'application/json' },
      }),
    )
    const client = createHttpClient({
      baseUrl: 'http://localhost:8000/api/v1',
      getToken: () => 'expired-token',
      fetchImpl: fetchMock,
      onUnauthorized,
    })

    await expect(client.getBlob('/verification-documents/5/download')).rejects.toMatchObject({
      name: 'ApiError',
      status: 401,
      message: 'Phiên đăng nhập đã hết hạn.',
    })
    expect(onUnauthorized).toHaveBeenCalledTimes(1)
  })
})
