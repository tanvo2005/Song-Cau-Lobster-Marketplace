import { useEffect, useRef, useState } from 'react'
import { Search, SlidersHorizontal, X } from 'lucide-react'
import { formatQuantityKg, parseQuantityInput } from '../../../lib/quantityFormat'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import {
  PUBLIC_SUPPLY_SORT_OPTIONS,
  countActiveFilters,
  validateQuantityRange,
} from '../constants/discoveryConstants'

/**
 * Thanh tìm kiếm, bộ lọc, Filter Chips và Mobile Filter Drawer bàn phím cho /nguon-cung (S3-04).
 * @param {{
 *   filters: { q: string, species_id: string, size_grade_id: string, area_id: string, min_qty: string, max_qty: string, sort: string, page: number },
 *   catalogs: { areas: Array<Record<string, any>>, species: Array<Record<string, any>>, sizeGrades: Array<Record<string, any>> },
 *   onApplyFilters: (patch: Record<string, string>) => void,
 *   onClearAll: () => void
 * }} props
 */
export function SupplyFilterBar({ filters, catalogs, onApplyFilters, onClearAll }) {
  const [keywordInput, setKeywordInput] = useState(filters.q)
  const [minQtyInput, setMinQtyInput] = useState(filters.min_qty)
  const [maxQtyInput, setMaxQtyInput] = useState(filters.max_qty)
  const [validationError, setValidationError] = useState('')
  const [isDrawerOpen, setIsDrawerOpen] = useState(false)
  const [drawerDraft, setDrawerDraft] = useState({
    species_id: filters.species_id,
    size_grade_id: filters.size_grade_id,
    area_id: filters.area_id,
    min_qty: filters.min_qty,
    max_qty: filters.max_qty,
    sort: filters.sort,
  })

  const drawerRef = useRef(null)
  const closeDrawerButtonRef = useRef(null)

  useEffect(() => {
    setKeywordInput(filters.q)
    setMinQtyInput(filters.min_qty)
    setMaxQtyInput(filters.max_qty)
    setValidationError('')
  }, [filters.q, filters.min_qty, filters.max_qty])

  useDialogFocusTrap({
    isOpen: isDrawerOpen,
    containerRef: drawerRef,
    initialFocusRef: closeDrawerButtonRef,
    onClose: () => setIsDrawerOpen(false),
  })

  const activeCount = countActiveFilters(filters)

  const handleSearchSubmit = (event) => {
    event.preventDefault()
    const error = validateQuantityRange(minQtyInput, maxQtyInput)
    if (error) {
      setValidationError(error)
      return
    }
    setValidationError('')
    const parsedMin = minQtyInput.trim() ? parseQuantityInput(minQtyInput, { allowZero: true }) : null
    const parsedMax = maxQtyInput.trim() ? parseQuantityInput(maxQtyInput, { allowZero: true }) : null
    onApplyFilters({
      q: keywordInput.trim(),
      min_qty: parsedMin?.ok ? parsedMin.canonical : '',
      max_qty: parsedMax?.ok ? parsedMax.canonical : '',
    })
  }

  const handleOpenDrawer = () => {
    setDrawerDraft({
      species_id: filters.species_id,
      size_grade_id: filters.size_grade_id,
      area_id: filters.area_id,
      min_qty: minQtyInput,
      max_qty: maxQtyInput,
      sort: filters.sort,
    })
    setValidationError('')
    setIsDrawerOpen(true)
  }

  const handleApplyDrawer = (event) => {
    event.preventDefault()
    const error = validateQuantityRange(drawerDraft.min_qty, drawerDraft.max_qty)
    if (error) {
      setValidationError(error)
      return
    }
    setValidationError('')
    const parsedMin = drawerDraft.min_qty.trim() ? parseQuantityInput(drawerDraft.min_qty, { allowZero: true }) : null
    const parsedMax = drawerDraft.max_qty.trim() ? parseQuantityInput(drawerDraft.max_qty, { allowZero: true }) : null
    onApplyFilters({
      q: keywordInput.trim(),
      species_id: drawerDraft.species_id,
      size_grade_id: drawerDraft.size_grade_id,
      area_id: drawerDraft.area_id,
      min_qty: parsedMin?.ok ? parsedMin.canonical : '',
      max_qty: parsedMax?.ok ? parsedMax.canonical : '',
      sort: drawerDraft.sort,
    })
    setIsDrawerOpen(false)
  }

  const chips = buildFilterChips(filters, catalogs)

  return (
    <section className="discovery-filter-panel" aria-label="Bộ lọc tìm kiếm nguồn cung">
      <form onSubmit={handleSearchSubmit} noValidate>
        <div className="discovery-search-row">
          <div className="discovery-search-field">
            <label className="sr-only" htmlFor="discovery-q">
              Tìm kiếm nguồn cung
            </label>
            <span className="discovery-search-field__icon">
              <Search size={18} aria-hidden="true" focusable="false" />
            </span>
            <input
              id="discovery-q"
              className="discovery-search-field__input"
              type="search"
              value={keywordInput}
              maxLength={100}
              placeholder="Tìm theo tiêu đề, mô tả, loại tôm..."
              onChange={(event) => setKeywordInput(event.target.value)}
            />
          </div>

          <button className="discovery-search-submit" type="submit">
            <Search size={16} aria-hidden="true" focusable="false" />
            <span>Tìm kiếm</span>
          </button>

          <button
            className="discovery-mobile-filter-toggle"
            type="button"
            aria-expanded={isDrawerOpen}
            aria-controls="discovery-filter-drawer"
            onClick={handleOpenDrawer}
          >
            <SlidersHorizontal size={16} aria-hidden="true" focusable="false" />
            <span>{activeCount > 0 ? `Bộ lọc (${activeCount})` : 'Bộ lọc'}</span>
          </button>
        </div>

        <div className="discovery-filter-grid">
          <div className="discovery-field">
            <label className="discovery-field__label" htmlFor="discovery-species">
              Loại tôm
            </label>
            <select
              id="discovery-species"
              className="discovery-control"
              value={filters.species_id}
              onChange={(event) => onApplyFilters({ species_id: event.target.value })}
            >
              <option value="">Tất cả loại tôm</option>
              {catalogs.species.map((item) => (
                <option key={item.id} value={String(item.id)}>
                  {item.name}
                </option>
              ))}
            </select>
          </div>

          <div className="discovery-field">
            <label className="discovery-field__label" htmlFor="discovery-size-grade">
              Kích cỡ
            </label>
            <select
              id="discovery-size-grade"
              className="discovery-control"
              value={filters.size_grade_id}
              onChange={(event) => onApplyFilters({ size_grade_id: event.target.value })}
            >
              <option value="">Tất cả kích cỡ</option>
              {catalogs.sizeGrades.map((item) => (
                <option key={item.id} value={String(item.id)}>
                  {item.name}
                </option>
              ))}
            </select>
          </div>

          <div className="discovery-field">
            <label className="discovery-field__label" htmlFor="discovery-area">
              Khu vực
            </label>
            <select
              id="discovery-area"
              className="discovery-control"
              value={filters.area_id}
              onChange={(event) => onApplyFilters({ area_id: event.target.value })}
            >
              <option value="">Tất cả khu vực</option>
              {catalogs.areas.map((item) => (
                <option key={item.id} value={String(item.id)}>
                  {item.name}
                </option>
              ))}
            </select>
          </div>

          <div className="discovery-field">
            <label className="discovery-field__label" htmlFor="discovery-min-qty">
              Số lượng tối thiểu (kg)
            </label>
            <input
              id="discovery-min-qty"
              className="discovery-control"
              type="text"
              inputMode="decimal"
              placeholder="VD: 50"
              value={minQtyInput}
              onChange={(event) => {
                setMinQtyInput(event.target.value)
                if (validationError) {
                  setValidationError('')
                }
              }}
            />
          </div>

          <div className="discovery-field">
            <label className="discovery-field__label" htmlFor="discovery-max-qty">
              Số lượng tối đa (kg)
            </label>
            <input
              id="discovery-max-qty"
              className="discovery-control"
              type="text"
              inputMode="decimal"
              placeholder="VD: 200"
              value={maxQtyInput}
              onChange={(event) => {
                setMaxQtyInput(event.target.value)
                if (validationError) {
                  setValidationError('')
                }
              }}
            />
          </div>

          <div className="discovery-field">
            <label className="discovery-field__label" htmlFor="discovery-sort">
              Sắp xếp
            </label>
            <select
              id="discovery-sort"
              className="discovery-control"
              value={filters.sort}
              onChange={(event) => onApplyFilters({ sort: event.target.value })}
            >
              {PUBLIC_SUPPLY_SORT_OPTIONS.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>
          </div>
        </div>
      </form>

      {validationError && !isDrawerOpen ? (
        <p className="discovery-validation-alert" role="alert">
          {validationError}
        </p>
      ) : null}

      {chips.length > 0 ? (
        <div className="discovery-chips-bar" aria-label="Tiêu chí đang lọc">
          {chips.map((chip) => (
            <button
              key={chip.key}
              className="discovery-chip"
              type="button"
              aria-label={`Bỏ lọc ${chip.removeLabel}`}
              onClick={() => onApplyFilters({ [chip.key]: '' })}
            >
              <span>{chip.display}</span>
              <X size={14} aria-hidden="true" focusable="false" />
            </button>
          ))}
          <button
            className="discovery-clear-all"
            type="button"
            onClick={onClearAll}
          >
            Xóa tất cả bộ lọc
          </button>
        </div>
      ) : null}

      {isDrawerOpen ? (
        <div className="discovery-drawer-backdrop">
          <button
            className="discovery-drawer-scrim"
            type="button"
            tabIndex={-1}
            aria-label="Đóng bộ lọc"
            onClick={() => setIsDrawerOpen(false)}
          />
          <div
            ref={drawerRef}
            id="discovery-filter-drawer"
            className="discovery-drawer"
            role="dialog"
            aria-modal="true"
            aria-label="Bộ lọc nguồn cung"
            tabIndex={-1}
          >
            <div className="discovery-drawer__header">
              <h2 className="discovery-drawer__title">Bộ lọc nguồn cung</h2>
              <button
                ref={closeDrawerButtonRef}
                className="discovery-drawer__close"
                type="button"
                aria-label="Đóng bộ lọc"
                onClick={() => setIsDrawerOpen(false)}
              >
                <X size={18} aria-hidden="true" focusable="false" />
              </button>
            </div>

            <form className="discovery-drawer__body" onSubmit={handleApplyDrawer} noValidate>
              <div className="discovery-field">
                <label className="discovery-field__label" htmlFor="drawer-species">
                  Loại tôm
                </label>
                <select
                  id="drawer-species"
                  className="discovery-control"
                  value={drawerDraft.species_id}
                  onChange={(event) =>
                    setDrawerDraft((prev) => ({ ...prev, species_id: event.target.value }))
                  }
                >
                  <option value="">Tất cả loại tôm</option>
                  {catalogs.species.map((item) => (
                    <option key={item.id} value={String(item.id)}>
                      {item.name}
                    </option>
                  ))}
                </select>
              </div>

              <div className="discovery-field">
                <label className="discovery-field__label" htmlFor="drawer-size-grade">
                  Kích cỡ
                </label>
                <select
                  id="drawer-size-grade"
                  className="discovery-control"
                  value={drawerDraft.size_grade_id}
                  onChange={(event) =>
                    setDrawerDraft((prev) => ({ ...prev, size_grade_id: event.target.value }))
                  }
                >
                  <option value="">Tất cả kích cỡ</option>
                  {catalogs.sizeGrades.map((item) => (
                    <option key={item.id} value={String(item.id)}>
                      {item.name}
                    </option>
                  ))}
                </select>
              </div>

              <div className="discovery-field">
                <label className="discovery-field__label" htmlFor="drawer-area">
                  Khu vực
                </label>
                <select
                  id="drawer-area"
                  className="discovery-control"
                  value={drawerDraft.area_id}
                  onChange={(event) =>
                    setDrawerDraft((prev) => ({ ...prev, area_id: event.target.value }))
                  }
                >
                  <option value="">Tất cả khu vực</option>
                  {catalogs.areas.map((item) => (
                    <option key={item.id} value={String(item.id)}>
                      {item.name}
                    </option>
                  ))}
                </select>
              </div>

              <div className="discovery-field">
                <label className="discovery-field__label" htmlFor="drawer-min-qty">
                  Số lượng tối thiểu (kg)
                </label>
                <input
                  id="drawer-min-qty"
                  className="discovery-control"
                  type="text"
                  inputMode="decimal"
                  placeholder="VD: 50"
                  value={drawerDraft.min_qty}
                  onChange={(event) =>
                    setDrawerDraft((prev) => ({ ...prev, min_qty: event.target.value }))
                  }
                />
              </div>

              <div className="discovery-field">
                <label className="discovery-field__label" htmlFor="drawer-max-qty">
                  Số lượng tối đa (kg)
                </label>
                <input
                  id="drawer-max-qty"
                  className="discovery-control"
                  type="text"
                  inputMode="decimal"
                  placeholder="VD: 200"
                  value={drawerDraft.max_qty}
                  onChange={(event) =>
                    setDrawerDraft((prev) => ({ ...prev, max_qty: event.target.value }))
                  }
                />
              </div>

              <div className="discovery-field">
                <label className="discovery-field__label" htmlFor="drawer-sort">
                  Sắp xếp
                </label>
                <select
                  id="drawer-sort"
                  className="discovery-control"
                  value={drawerDraft.sort}
                  onChange={(event) =>
                    setDrawerDraft((prev) => ({ ...prev, sort: event.target.value }))
                  }
                >
                  {PUBLIC_SUPPLY_SORT_OPTIONS.map((option) => (
                    <option key={option.value} value={option.value}>
                      {option.label}
                    </option>
                  ))}
                </select>
              </div>

              {validationError ? (
                <p className="discovery-validation-alert" role="alert">
                  {validationError}
                </p>
              ) : null}

              <div className="discovery-drawer__footer">
                <button
                  className="button button--small button--outline"
                  type="button"
                  onClick={() => {
                    onClearAll()
                    setIsDrawerOpen(false)
                  }}
                >
                  Xóa bộ lọc
                </button>
                <button className="discovery-search-submit" type="submit">
                  Áp dụng
                </button>
              </div>
            </form>
          </div>
        </div>
      ) : null}
    </section>
  )
}

/**
 * Tạo danh sách Filter Chips rõ nghĩa từ bộ lọc hiện tại.
 */
function buildFilterChips(filters, catalogs) {
  const chips = []

  if (filters.q) {
    chips.push({
      key: 'q',
      removeLabel: `từ khóa ${filters.q}`,
      display: `Từ khóa: ${filters.q}`,
    })
  }

  if (filters.species_id) {
    const match = catalogs.species.find((item) => String(item.id) === filters.species_id)
    const label = match?.name || `#${filters.species_id}`
    chips.push({
      key: 'species_id',
      removeLabel: `loại tôm ${label}`,
      display: `Loại tôm: ${label}`,
    })
  }

  if (filters.size_grade_id) {
    const match = catalogs.sizeGrades.find((item) => String(item.id) === filters.size_grade_id)
    const label = match?.name || `#${filters.size_grade_id}`
    chips.push({
      key: 'size_grade_id',
      removeLabel: `kích cỡ ${label}`,
      display: `Kích cỡ: ${label}`,
    })
  }

  if (filters.area_id) {
    const match = catalogs.areas.find((item) => String(item.id) === filters.area_id)
    const label = match?.name || `#${filters.area_id}`
    chips.push({
      key: 'area_id',
      removeLabel: `khu vực ${label}`,
      display: `Khu vực: ${label}`,
    })
  }

  if (filters.min_qty) {
    const minLabel = formatQuantityKg(filters.min_qty)
    chips.push({
      key: 'min_qty',
      removeLabel: `số lượng tối thiểu ${minLabel}`,
      display: `Từ: ${minLabel}`,
    })
  }

  if (filters.max_qty) {
    const maxLabel = formatQuantityKg(filters.max_qty)
    chips.push({
      key: 'max_qty',
      removeLabel: `số lượng tối đa ${maxLabel}`,
      display: `Đến: ${maxLabel}`,
    })
  }

  return chips
}
