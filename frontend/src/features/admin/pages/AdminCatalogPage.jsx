import { useCallback, useEffect, useRef, useState } from 'react'
import { Plus, RefreshCw, X } from 'lucide-react'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import {
  createAdminCatalogItem,
  fetchAdminCatalog,
  updateAdminCatalogItem,
} from '../api/adminApi'
import { AdminWorkspaceLayout } from '../components/AdminWorkspaceLayout'

const CATALOG_TABS = Object.freeze([
  { id: 'areas', label: 'Khu vực Sông Cầu' },
  { id: 'lobster-species', label: 'Loại tôm hùm' },
  { id: 'size-grades', label: 'Phân hạng kích cỡ' },
])

export function AdminCatalogPage() {
  const [activeTab, setActiveTab] = useState('areas')
  const [items, setItems] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [successMsg, setSuccessMsg] = useState('')

  const [modalMode, setModalMode] = useState(null) // 'create' | 'edit' | null
  const [editingItem, setEditingItem] = useState(null)
  const [formState, setFormState] = useState({
    code: '',
    name: '',
    level: 'ward',
    scientific_name: '',
    min_weight_g: '',
    max_weight_g: '',
    sort_order: '0',
    is_active: true,
  })
  const [formError, setFormError] = useState('')
  const [submitting, setSubmitting] = useState(false)

  const dialogRef = useRef(null)
  const codeRef = useRef(null)
  const maxWeightRef = useRef(null)

  const loadCatalog = useCallback(async (resource) => {
    setLoading(true)
    setError('')
    try {
      const data = await fetchAdminCatalog(resource)
      setItems(data)
    } catch (err) {
      setError(err?.message || 'Không thể tải danh mục hệ thống.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadCatalog(activeTab)
  }, [activeTab, loadCatalog])

  useDialogFocusTrap({
    isOpen: modalMode !== null,
    containerRef: dialogRef,
    initialFocusRef: codeRef,
    onClose: () => {
      if (!submitting) setModalMode(null)
    },
  })

  function openCreateModal() {
    setEditingItem(null)
    setFormState({
      code: '',
      name: '',
      level: 'ward',
      scientific_name: '',
      min_weight_g: '',
      max_weight_g: '',
      sort_order: '0',
      is_active: true,
    })
    setFormError('')
    setModalMode('create')
  }

  function openEditModal(item) {
    setEditingItem(item)
    setFormState({
      code: item.code || '',
      name: item.name || '',
      level: item.level || 'ward',
      scientific_name: item.scientific_name || '',
      min_weight_g: item.min_weight_g !== null && item.min_weight_g !== undefined ? String(item.min_weight_g) : '',
      max_weight_g: item.max_weight_g !== null && item.max_weight_g !== undefined ? String(item.max_weight_g) : '',
      sort_order: String(item.sort_order ?? 0),
      is_active: Boolean(item.is_active),
    })
    setFormError('')
    setModalMode('edit')
  }

  async function handleSave(e) {
    e.preventDefault()
    if (submitting) return
    if (!formState.code.trim() || !formState.name.trim()) {
      setFormError('Vui lòng nhập đầy đủ mã danh mục và tên hiển thị.')
      codeRef.current?.focus()
      return
    }

    const payload = {
      code: formState.code.trim(),
      name: formState.name.trim(),
      sort_order: Number(formState.sort_order) || 0,
      is_active: Boolean(formState.is_active),
    }

    if (activeTab === 'areas') {
      payload.level = formState.level
    } else if (activeTab === 'lobster-species') {
      payload.scientific_name = formState.scientific_name.trim() || null
    } else if (activeTab === 'size-grades') {
      const minW = formState.min_weight_g.trim() === '' ? null : Number(formState.min_weight_g)
      const maxW = formState.max_weight_g.trim() === '' ? null : Number(formState.max_weight_g)
      if (minW !== null && maxW !== null && maxW < minW) {
        setFormError('Khối lượng tối đa phải lớn hơn hoặc bằng khối lượng tối thiểu.')
        maxWeightRef.current?.focus()
        return
      }
      payload.min_weight_g = minW
      payload.max_weight_g = maxW
    }

    setFormError('')
    setSubmitting(true)
    setSuccessMsg('')
    try {
      if (modalMode === 'edit' && editingItem) {
        await updateAdminCatalogItem(activeTab, editingItem.id, payload)
        setSuccessMsg('Đã cập nhật mục danh mục thành công.')
      } else {
        await createAdminCatalogItem(activeTab, payload)
        setSuccessMsg('Đã thêm mục danh mục thành công.')
      }
      setModalMode(null)
      await loadCatalog(activeTab)
    } catch (err) {
      setFormError(err?.message || 'Không thể lưu mục danh mục.')
    } finally {
      setSubmitting(false)
    }
  }

  async function handleToggleActive(item) {
    setSuccessMsg('')
    setError('')
    try {
      await updateAdminCatalogItem(activeTab, item.id, { is_active: !item.is_active })
      setSuccessMsg(`Đã cập nhật trạng thái của ${item.name}.`)
      await loadCatalog(activeTab)
    } catch (err) {
      setError(err?.message || 'Không thể đổi trạng thái mục danh mục.')
    }
  }

  return (
    <AdminWorkspaceLayout
      activeNavId="catalog"
      pageTitle="Quản lý danh mục"
      pageSubtitle="Quản trị khu vực Sông Cầu, loại tôm hùm và phân hạng kích cỡ hiển thị trên nền tảng."
      breadcrumbLabel="Danh mục"
      headerAction={
        <button type="button" className="farm-btn farm-btn--primary" onClick={openCreateModal}>
          <Plus size={16} aria-hidden="true" focusable="false" />
          <span>Thêm mới</span>
        </button>
      }
    >
      <div className="farm-stack">
        <div className="farm-filter-bar" role="tablist" aria-label="Nhóm danh mục hệ thống">
          {CATALOG_TABS.map((tab) => (
            <button
              key={tab.id}
              type="button"
              role="tab"
              aria-selected={activeTab === tab.id}
              className={`farm-btn farm-btn--sm ${activeTab === tab.id ? 'farm-btn--secondary' : 'farm-btn--ghost'}`}
              onClick={() => setActiveTab(tab.id)}
            >
              {tab.label}
            </button>
          ))}
        </div>

        {successMsg ? (
          <p className="farm-alert--success" role="status">
            {successMsg}
          </p>
        ) : null}

        {loading ? (
          <div className="farm-card" role="status">
            <p className="farm-card__desc">Đang tải dữ liệu danh mục...</p>
          </div>
        ) : error ? (
          <div className="farm-card farm-stack" role="alert">
            <p className="farm-error-text">{error}</p>
            <div>
              <button
                type="button"
                className="farm-btn farm-btn--secondary"
                onClick={() => loadCatalog(activeTab)}
              >
                <RefreshCw size={16} aria-hidden="true" focusable="false" />
                <span>Thử lại</span>
              </button>
            </div>
          </div>
        ) : items.length === 0 ? (
          <div className="farm-card">
            <h2 className="farm-card__title">Chưa có mục danh mục</h2>
            <p className="farm-card__desc">Hãy nhấn nút Thêm mới để tạo mục đầu tiên cho danh mục này.</p>
          </div>
        ) : (
          <>
            <div className="farm-table-wrap">
              <table className="farm-table">
                <thead>
                  <tr>
                    <th>Mã</th>
                    <th>Tên hiển thị</th>
                    <th>Chi tiết</th>
                    <th>Thứ tự</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((item) => (
                    <tr key={item.id}>
                      <td><strong>{item.code}</strong></td>
                      <td>{item.name}</td>
                      <td>
                        {activeTab === 'areas'
                          ? item.level
                          : activeTab === 'lobster-species'
                            ? item.scientific_name || '—'
                            : `${item.min_weight_g ?? '—'}g – ${item.max_weight_g ?? '—'}g`}
                      </td>
                      <td className="tabular-nums">{item.sort_order}</td>
                      <td>
                        <StatusBadge
                          label={item.is_active ? 'Đang bật' : 'Đang tắt'}
                          tone={item.is_active ? 'success' : 'neutral'}
                          icon={item.is_active ? 'checkCircle' : 'eyeOff'}
                        />
                      </td>
                      <td>
                        <div className="farm-actions-inline">
                          <button
                            type="button"
                            className="farm-btn farm-btn--sm farm-btn--secondary"
                            onClick={() => openEditModal(item)}
                          >
                            Sửa
                          </button>
                          <button
                            type="button"
                            className="farm-btn farm-btn--sm farm-btn--ghost"
                            onClick={() => handleToggleActive(item)}
                          >
                            {item.is_active ? 'Tắt' : 'Bật'}
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            <div className="farm-mobile-cards">
              {items.map((item) => (
                <article key={item.id} className="farm-card farm-stack">
                  <div className="farm-card__header">
                    <div>
                      <p className="farm-table__title">{item.name}</p>
                      <p className="farm-table__sub">{item.code}</p>
                    </div>
                    <StatusBadge
                      label={item.is_active ? 'Đang bật' : 'Đang tắt'}
                      tone={item.is_active ? 'success' : 'neutral'}
                      icon={item.is_active ? 'checkCircle' : 'eyeOff'}
                    />
                  </div>
                  <div className="farm-actions-inline">
                    <button
                      type="button"
                      className="farm-btn farm-btn--sm farm-btn--secondary"
                      onClick={() => openEditModal(item)}
                    >
                      Sửa
                    </button>
                    <button
                      type="button"
                      className="farm-btn farm-btn--sm farm-btn--ghost"
                      onClick={() => handleToggleActive(item)}
                    >
                      {item.is_active ? 'Tắt' : 'Bật'}
                    </button>
                  </div>
                </article>
              ))}
            </div>
          </>
        )}
      </div>

      {modalMode ? (
        <div className="farm-modal-backdrop" role="presentation">
          <div
            ref={dialogRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="admin-catalog-modal-title"
          >
            <div className="farm-modal__header">
              <h2 id="admin-catalog-modal-title" className="farm-card__title">
                {modalMode === 'edit' ? 'Cập nhật danh mục' : 'Thêm mục danh mục mới'}
              </h2>
              <button
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng"
                disabled={submitting}
                onClick={() => setModalMode(null)}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <div className="farm-modal__body">
              <form className="farm-form" onSubmit={handleSave} noValidate>
                {formError ? (
                  <p className="farm-error-text" role="alert">
                    {formError}
                  </p>
                ) : null}

                <div className="farm-field">
                  <label className="farm-label" htmlFor="cat-code">
                    Mã danh mục <span aria-hidden="true">*</span>
                  </label>
                  <input
                    ref={codeRef}
                    id="cat-code"
                    type="text"
                    className="farm-input"
                    value={formState.code}
                    onChange={(e) => setFormState((s) => ({ ...s, code: e.target.value }))}
                    disabled={submitting}
                  />
                </div>

                <div className="farm-field">
                  <label className="farm-label" htmlFor="cat-name">
                    Tên hiển thị <span aria-hidden="true">*</span>
                  </label>
                  <input
                    id="cat-name"
                    type="text"
                    className="farm-input"
                    value={formState.name}
                    onChange={(e) => setFormState((s) => ({ ...s, name: e.target.value }))}
                    disabled={submitting}
                  />
                </div>

                {activeTab === 'areas' ? (
                  <div className="farm-field">
                    <label className="farm-label" htmlFor="cat-level">
                      Cấp hành chính
                    </label>
                    <select
                      id="cat-level"
                      className="farm-input"
                      value={formState.level}
                      onChange={(e) => setFormState((s) => ({ ...s, level: e.target.value }))}
                      disabled={submitting}
                    >
                      <option value="ward">Phường / Xã (ward)</option>
                      <option value="district">Thị xã / Huyện (district)</option>
                      <option value="zone">Vùng nuôi (zone)</option>
                    </select>
                  </div>
                ) : null}

                {activeTab === 'lobster-species' ? (
                  <div className="farm-field">
                    <label className="farm-label" htmlFor="cat-sci">
                      Tên khoa học
                    </label>
                    <input
                      id="cat-sci"
                      type="text"
                      className="farm-input"
                      value={formState.scientific_name}
                      onChange={(e) => setFormState((s) => ({ ...s, scientific_name: e.target.value }))}
                      disabled={submitting}
                    />
                  </div>
                ) : null}

                {activeTab === 'size-grades' ? (
                  <div className="admin-kv-grid">
                    <div className="farm-field">
                      <label className="farm-label" htmlFor="cat-min-w">
                        Khối lượng tối thiểu (g)
                      </label>
                      <input
                        id="cat-min-w"
                        type="number"
                        min="1"
                        className="farm-input"
                        value={formState.min_weight_g}
                        onChange={(e) => setFormState((s) => ({ ...s, min_weight_g: e.target.value }))}
                        disabled={submitting}
                      />
                    </div>
                    <div className="farm-field">
                      <label className="farm-label" htmlFor="cat-max-w">
                        Khối lượng tối đa (g)
                      </label>
                      <input
                        ref={maxWeightRef}
                        id="cat-max-w"
                        type="number"
                        min="1"
                        className="farm-input"
                        value={formState.max_weight_g}
                        onChange={(e) => setFormState((s) => ({ ...s, max_weight_g: e.target.value }))}
                        disabled={submitting}
                      />
                    </div>
                  </div>
                ) : null}

                <div className="farm-field">
                  <label className="farm-label" htmlFor="cat-sort">
                    Thứ tự sắp xếp
                  </label>
                  <input
                    id="cat-sort"
                    type="number"
                    min="0"
                    className="farm-input"
                    value={formState.sort_order}
                    onChange={(e) => setFormState((s) => ({ ...s, sort_order: e.target.value }))}
                    disabled={submitting}
                  />
                </div>

                <div className="farm-modal__actions">
                  <button
                    type="button"
                    className="farm-btn farm-btn--secondary"
                    disabled={submitting}
                    onClick={() => setModalMode(null)}
                  >
                    Hủy
                  </button>
                  <button type="submit" className="farm-btn farm-btn--primary" disabled={submitting}>
                    {submitting ? 'Đang lưu...' : 'Lưu danh mục'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      ) : null}
    </AdminWorkspaceLayout>
  )
}
