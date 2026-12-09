import { SELF_REGISTRABLE_ROLES } from '../utils/registerValidation'

/**
 * Nhóm radio card chọn vai trò tự đăng ký.
 * @param {{ value: string, onChange: (roleCode: string) => void, error?: string, disabled?: boolean }} props
 */
export function RoleSelector({ value, onChange, error = '', disabled = false }) {
  const errorId = error ? 'register-role-error' : undefined

  return (
    <fieldset
      className="auth-role-fieldset"
      aria-describedby={errorId}
      aria-invalid={error ? 'true' : undefined}
    >
      <legend className="auth-field__label">Vai trò tham gia</legend>
      <div className="auth-role-grid">
        {SELF_REGISTRABLE_ROLES.map((roleOption) => {
          const isSelected = value === roleOption.code
          const inputId = `register-role-${roleOption.code.toLowerCase()}`

          return (
            <div
              key={roleOption.code}
              className={`auth-role-card${isSelected ? ' auth-role-card--selected' : ''}`}
            >
              <input
                id={inputId}
                className="auth-role-card__input"
                type="radio"
                name="role"
                value={roleOption.code}
                checked={isSelected}
                disabled={disabled}
                onChange={() => onChange(roleOption.code)}
              />
              <label htmlFor={inputId} className="auth-role-card__content">
                <span className="auth-role-card__title">{roleOption.label}</span>
                <span className="auth-role-card__description">{roleOption.description}</span>
              </label>
            </div>
          )
        })}
      </div>
      {error ? (
        <p className="auth-field__error" id={errorId} role="status">
          {error}
        </p>
      ) : null}
    </fieldset>
  )
}
