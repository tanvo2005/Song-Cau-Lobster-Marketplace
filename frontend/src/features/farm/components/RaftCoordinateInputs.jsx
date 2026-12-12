/**
 * Cặp ô nhập tay Vĩ độ / Kinh độ (giữ nguyên id, name, label và aria-describedby cho a11y).
 */
export function RaftCoordinateInputs({
  latitude,
  longitude,
  latitudeError = '',
  longitudeError = '',
  disabled = false,
  onLatitudeChange,
  onLongitudeChange,
}) {
  return (
    <div className="farm-form-grid farm-form-grid--two">
      <div className="farm-field">
        <label className="farm-field__label" htmlFor="raft-latitude">
          Vĩ độ
        </label>
        <input
          id="raft-latitude"
          name="latitude"
          type="text"
          inputMode="decimal"
          className="farm-input"
          placeholder="VD: 13.45123"
          value={latitude}
          disabled={disabled}
          aria-invalid={latitudeError ? 'true' : undefined}
          aria-describedby={latitudeError ? 'raft-latitude-error' : undefined}
          onChange={(event) => onLatitudeChange(event.target.value)}
        />
        {latitudeError ? (
          <p className="farm-field__error" id="raft-latitude-error">
            {latitudeError}
          </p>
        ) : null}
      </div>

      <div className="farm-field">
        <label className="farm-field__label" htmlFor="raft-longitude">
          Kinh độ
        </label>
        <input
          id="raft-longitude"
          name="longitude"
          type="text"
          inputMode="decimal"
          className="farm-input"
          placeholder="VD: 109.22345"
          value={longitude}
          disabled={disabled}
          aria-invalid={longitudeError ? 'true' : undefined}
          aria-describedby={longitudeError ? 'raft-longitude-error' : undefined}
          onChange={(event) => onLongitudeChange(event.target.value)}
        />
        {longitudeError ? (
          <p className="farm-field__error" id="raft-longitude-error">
            {longitudeError}
          </p>
        ) : null}
      </div>
    </div>
  )
}
