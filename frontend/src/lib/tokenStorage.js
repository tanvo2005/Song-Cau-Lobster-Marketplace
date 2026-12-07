import { AUTH_STORAGE_KEY } from '../constants/auth'

/**
 * Kiểm tra an toàn khả năng truy cập localStorage của trình duyệt.
 * @returns {Storage | null}
 */
function getSafeStorage() {
  if (typeof window === 'undefined') {
    return null
  }

  try {
    return window.localStorage ?? null
  } catch {
    return null
  }
}

/**
 * Lấy Bearer token đang lưu trong localStorage.
 * @returns {string | null}
 */
export function getToken() {
  const storage = getSafeStorage()
  if (!storage) {
    return null
  }

  try {
    const token = storage.getItem(AUTH_STORAGE_KEY)
    return token && token.trim() !== '' ? token : null
  } catch {
    return null
  }
}

/**
 * Lưu Bearer token vào localStorage; xóa nếu giá trị rỗng.
 * @param {string | null | undefined} token
 * @returns {boolean}
 */
export function setToken(token) {
  if (typeof token !== 'string' || token.trim() === '') {
    return clearToken()
  }

  const storage = getSafeStorage()
  if (!storage) {
    return false
  }

  try {
    storage.setItem(AUTH_STORAGE_KEY, token)
    return true
  } catch {
    return false
  }
}

/**
 * Xóa Bearer token khỏi localStorage.
 * @returns {boolean}
 */
export function clearToken() {
  const storage = getSafeStorage()
  if (!storage) {
    return false
  }

  try {
    storage.removeItem(AUTH_STORAGE_KEY)
    return true
  } catch {
    return false
  }
}
