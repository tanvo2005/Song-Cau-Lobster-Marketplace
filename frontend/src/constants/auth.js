/**
 * Mã vai trò người dùng trong hệ thống SC-Lobster.
 * @readonly
 * @enum {string}
 */
export const ROLE_CODES = Object.freeze({
  FARMER: 'FARMER',
  TRADER: 'TRADER',
  CUSTOMER: 'CUSTOMER',
  ADMIN: 'ADMIN',
})

/**
 * Trạng thái tài khoản người dùng.
 * @readonly
 * @enum {string}
 */
export const USER_STATUS = Object.freeze({
  PENDING: 'pending',
  ACTIVE: 'active',
  LOCKED: 'locked',
})

/**
 * Trạng thái phiên xác thực trên giao diện.
 * @readonly
 * @enum {string}
 */
export const AUTH_STATUS = Object.freeze({
  IDLE: 'idle',
  LOADING: 'loading',
  AUTHENTICATED: 'authenticated',
  UNAUTHENTICATED: 'unauthenticated',
})

/** Khóa lưu Bearer token trong localStorage theo ADR-0002. */
export const AUTH_STORAGE_KEY = 'sc_lobster_auth_token'

/**
 * Đường dẫn trang chính mặc định theo từng vai trò.
 * @readonly
 */
export const ROLE_HOME_PATHS = Object.freeze({
  [ROLE_CODES.FARMER]: '/ho-nuoi',
  [ROLE_CODES.TRADER]: '/thuong-lai',
  [ROLE_CODES.CUSTOMER]: '/khach-hang',
  [ROLE_CODES.ADMIN]: '/quan-tri',
})

/**
 * Trả về đường dẫn trang chính tương ứng với mã vai trò.
 * @param {string | null | undefined} roleCode
 * @returns {string}
 */
export function getRoleHomePath(roleCode) {
  if (typeof roleCode === 'string' && ROLE_HOME_PATHS[roleCode]) {
    return ROLE_HOME_PATHS[roleCode]
  }

  return '/'
}

/**
 * Kiểm tra đường dẫn điều hướng nội bộ an toàn sau khi đăng nhập (tránh open redirect).
 * @param {unknown} candidate
 * @param {string} fallback
 * @returns {string}
 */
export function resolveSafeInternalPath(candidate, fallback) {
  if (
    typeof candidate === 'string'
    && candidate.startsWith('/')
    && !candidate.startsWith('//')
    && candidate !== '/dang-nhap'
    && candidate !== '/dang-ky'
    && candidate !== '/khong-co-quyen'
  ) {
    return candidate
  }

  return fallback
}

/**
 * Thông báo tiếng Việt mặc định cho trạng thái xác thực và lỗi HTTP (NFR07).
 * @readonly
 */
export const AUTH_MESSAGES = Object.freeze({
  loading: 'Đang tải dữ liệu...',
  unauthenticated: 'Bạn chưa đăng nhập.',
  sessionExpired: 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.',
  forbidden: 'Bạn không có quyền thực hiện chức năng này.',
  networkError: 'Không thể kết nối tới máy chủ. Vui lòng kiểm tra mạng và thử lại.',
  unknownError: 'Đã xảy ra lỗi không mong muốn. Vui lòng thử lại sau.',
})
