const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

/**
 * @typedef {Object} LoginFormValues
 * @property {string} email
 * @property {string} password
 */

/**
 * Chuẩn hóa dữ liệu biểu mẫu đăng nhập trước khi kiểm tra và gửi API.
 * @param {LoginFormValues} values
 * @returns {LoginFormValues}
 */
export function normalizeLoginInput(values) {
  return {
    email: typeof values.email === 'string' ? values.email.trim().toLowerCase() : '',
    password: typeof values.password === 'string' ? values.password : '',
  }
}

/**
 * Kiểm tra dữ liệu đăng nhập phía client theo quy tắc của LoginRequest.
 * @param {LoginFormValues} values
 * @returns {{ isValid: boolean, errors: Record<string, string>, payload: LoginFormValues }}
 */
export function validateLoginForm(values) {
  const payload = normalizeLoginInput(values)
  /** @type {Record<string, string>} */
  const errors = {}

  if (!payload.email) {
    errors.email = 'Vui lòng nhập email.'
  } else if (!EMAIL_PATTERN.test(payload.email)) {
    errors.email = 'Email phải là địa chỉ email hợp lệ.'
  } else if (payload.email.length > 190) {
    errors.email = 'Email không được dài hơn 190 ký tự.'
  }

  if (!payload.password) {
    errors.password = 'Vui lòng nhập mật khẩu.'
  }

  return {
    isValid: Object.keys(errors).length === 0,
    errors,
    payload,
  }
}
