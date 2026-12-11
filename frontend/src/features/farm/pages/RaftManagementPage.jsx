import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  AlertTriangle,
  Anchor,
  CheckCircle2,
  Lock,
  MapPin,
  Plus,
  Waves,
} from 'lucide-react'
import { AUTH_MESSAGES } from '../../../constants/auth'
import { ApiError } from '../../../lib/httpClient'
import {
  activateRaft,
  createRaft,
  deactivateRaft,
  fetchAreas,
  fetchOwnedRafts,
  updateRaft,
} from '../api/farmApi'
import { FarmerWorkspaceLayout } from '../components/FarmerWorkspaceLayout'
import { RaftFormModal } from '../components/RaftFormModal'
import { RaftToggleStatusModal } from '../components/RaftToggleStatusModal'
import { StatusBadge } from '../components/StatusBadge'
import { LOCATION_PRIVACY_META, RAFT_STATUS_META } from '../constants/farmConstants'

const PER_PAGE = 10

/**
 * Trang Quản lý Bè nuôi (/ho-nuoi/be-nuoi).
 */
export function RaftManagementPage() {
  const [areas, setAreas] = useState([])
  const [areasError, setAreasError] = useState('')
  const [areasReloadTick, setAreasReloadTick] = useState(0)
  const [rafts, setRafts] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, per_page: PER_PAGE, total: 0 })
  const [statusFilter, setStatusFilter] = useState('')
  const [areaFilter, setAreaFilter] = useState('')
  const [page, setPage] = useState(1)
  const [reloadTick, setReloadTick] = useState(0)

  const [isLoading, setIsLoading] = useState(true)
  const [loadError, setLoadError] = useState('')
  const [requiresFarmProfile, setRequiresFarmProfile] = useState(false)
  const [noticeMessage, setNoticeMessage] = useState('')

  const [isFormOpen, setIsFormOpen] = useState(false)
  const [editingRaft, setEditingRaft] = useState(null)

  const [togglingRaft, setTogglingRaft] = useState(null)
  const [isToggling, setIsToggling] = useState(false)
  const [toggleError, setToggleError] = useState('')

  useEffect(() => {
    const controller = new AbortController()
    setAreasError('')
    fetchAreas({ signal: controller.signal })
      .then((list) => {
        if (!controller.signal.aborted) {
          setAreas(list)
        }
      })
      .catch((error) => {
        if (controller.signal.aborted || error?.name === 'AbortError') {
          return
        }
        setAreasError(
          error instanceof ApiError ? error.message : 'Không thể tải danh mục khu vực. Vui lòng thử lại.',
        )
      })
    return () => controller.abort()
  }, [areasReloadTick])

  const loadRafts = useCallback(async (signal) => {
    setIsLoading(true)
    setLoadError('')

    try {
      const result = await fetchOwnedRafts({
        status: statusFilter,
        areaId: areaFilter,
        page,
        perPage: PER_PAGE,
        signal,
      })

      if (signal?.aborted) {
        return
      }

      setRequiresFarmProfile(false)
      setRafts(result.items)
      setMeta(result.meta)
    } catch (error) {
      if (error?.name === 'AbortError') {
        return
      }

      if (error instanceof ApiError && error.status === 409) {
        setRequiresFarmProfile(true)
        setRafts([])
        return
      }

      setLoadError(error instanceof ApiError ? error.message : AUTH_MESSAGES.unknownError)
    } finally {
      if (!signal?.aborted) {
        setIsLoading(false)
      }
    }
  }, [statusFilter, areaFilter, page])

  useEffect(() => {
    const controller = new AbortController()
    loadRafts(controller.signal)
    return () => controller.abort()
  }, [loadRafts, reloadTick])

  const hasActiveFilters = statusFilter !== '' || areaFilter !== ''

  const clearFilters = () => {
    setStatusFilter('')
    setAreaFilter('')
    setPage(1)
  }

  const openCreateModal = () => {
    setEditingRaft(null)
    setIsFormOpen(true)
  }

  const openEditModal = (raft) => {
    setEditingRaft(raft)
    setIsFormOpen(true)
  }

  const handleSaveRaft = async (payload) => {
    if (editingRaft) {
      try {
        const result = await updateRaft(editingRaft.id, payload)
        setIsFormOpen(false)
        setEditingRaft(null)
        setNoticeMessage(result.message)
        setReloadTick((tick) => tick + 1)
      } catch (error) {
        if (error instanceof ApiError && (error.status === 403 || error.status === 404)) {
          setReloadTick((tick) => tick + 1)
        }
        throw error
      }
      return
    }

    try {
      const result = await createRaft(payload)
      setIsFormOpen(false)
      setNoticeMessage(result.message)
      setPage(1)
      setReloadTick((tick) => tick + 1)
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        setIsFormOpen(false)
        setRequiresFarmProfile(true)
        return
      }
      throw error
    }
  }

  const handleConfirmToggle = async () => {
    if (!togglingRaft || isToggling) {
      return
    }

    setIsToggling(true)
    setToggleError('')

    try {
      const result =
        togglingRaft.status === 'active'
          ? await deactivateRaft(togglingRaft.id)
          : await activateRaft(togglingRaft.id)

      setTogglingRaft(null)
      setNoticeMessage(result.message)
      setReloadTick((tick) => tick + 1)
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        setToggleError(error.message)
        setReloadTick((tick) => tick + 1)
      } else {
        setToggleError(error instanceof ApiError ? error.message : AUTH_MESSAGES.unknownError)
      }
    } finally {
      setIsToggling(false)
    }
  }

  const hasCoordinates = (raft) =>
    raft?.latitude !== null &&
    raft?.latitude !== undefined &&
    raft?.longitude !== null &&
    raft?.longitude !== undefined

  return (
    <FarmerWorkspaceLayout
      activeNavId="rafts"
      breadcrumbLabel="Bè nuôi"
      pageTitle="Quản lý bè nuôi"
      pageSubtitle="Theo dõi danh sách lồng bè theo khu vực Sông Cầu, lưu tọa độ riêng tư và kiểm soát trạng thái sử dụng bè."
    >
      {requiresFarmProfile ? (
        <div className="farm-card farm-card--centered">
          <div className="farm-state-heading">
            <Anchor className="farm-state-heading__icon" size={22} aria-hidden="true" focusable="false" />
            <h2 className="farm-card__heading">Cần khai báo hồ sơ hộ nuôi trước</h2>
          </div>
          <p className="farm-copy">
            Mỗi bè nuôi cần gắn với hồ sơ hộ nuôi của bạn. Hãy hoàn tất hồ sơ hộ nuôi trước khi thêm
            bè.
          </p>
          <Link to="/ho-nuoi/ho-so-ho-nuoi" className="farm-btn farm-btn--primary">
            Khai báo hồ sơ hộ nuôi ngay
          </Link>
        </div>
      ) : (
        <div className="farm-stack">
          <div className="farm-toolbar">
            <div className="farm-toolbar__filters">
              <div className="farm-field farm-toolbar__control">
                <label className="farm-field__label" htmlFor="raft-filter-status">
                  Lọc theo trạng thái
                </label>
                <select
                  id="raft-filter-status"
                  className="farm-input"
                  value={statusFilter}
                  onChange={(event) => {
                    setStatusFilter(event.target.value)
                    setPage(1)
                  }}
                >
                  <option value="">Tất cả trạng thái</option>
                  <option value="active">Đang hoạt động</option>
                  <option value="inactive">Ngừng sử dụng</option>
                </select>
              </div>

              <div className="farm-field farm-toolbar__control">
                <label className="farm-field__label" htmlFor="raft-filter-area">
                  Lọc theo khu vực
                </label>
                <select
                  id="raft-filter-area"
                  className="farm-input"
                  value={areaFilter}
                  onChange={(event) => {
                    setAreaFilter(event.target.value)
                    setPage(1)
                  }}
                >
                  <option value="">Tất cả khu vực</option>
                  {areas.map((area) => (
                    <option key={area.id} value={String(area.id)}>
                      {area.name}
                    </option>
                  ))}
                </select>
              </div>

              {hasActiveFilters ? (
                <button type="button" className="farm-btn--text" onClick={clearFilters}>
                  Xóa bộ lọc
                </button>
              ) : null}
            </div>

            <button
              type="button"
              className="farm-btn farm-btn--primary shrink-0"
              onClick={openCreateModal}
            >
              <Plus size={18} aria-hidden="true" focusable="false" />
              <span>Thêm bè nuôi</span>
            </button>
          </div>

          {areasError ? (
            <div className="farm-notice farm-notice--danger farm-notice--with-action" role="alert">
              <div className="farm-notice__content">
                <AlertTriangle
                  className="farm-notice__icon"
                  size={18}
                  aria-hidden="true"
                  focusable="false"
                />
                <span>{areasError}</span>
              </div>
              <button
                type="button"
                className="farm-btn farm-btn--secondary farm-btn--compact"
                onClick={() => setAreasReloadTick((tick) => tick + 1)}
              >
                Tải lại khu vực
              </button>
            </div>
          ) : null}

          <div className="farm-notice farm-notice--mint">
            <Lock className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
            <span>
              Thông tin bè nuôi công khai chỉ hiển thị cấp khu vực. Tọa độ chính xác (nếu bạn nhập)
              luôn ở chế độ riêng tư.
            </span>
          </div>

          {noticeMessage ? (
            <div className="farm-notice farm-notice--success" role="status" aria-live="polite">
              <CheckCircle2
                className="farm-notice__icon"
                size={18}
                aria-hidden="true"
                focusable="false"
              />
              <span>{noticeMessage}</span>
            </div>
          ) : null}

          {isLoading ? (
            <div
              className="farm-card farm-stack"
              role="status"
              aria-live="polite"
              aria-label="Đang tải danh sách bè nuôi"
            >
              <span className="sr-only">Đang tải danh sách bè nuôi...</span>
              <div className="farm-skeleton h-10 w-full" />
              <div className="farm-skeleton h-12 w-full" />
              <div className="farm-skeleton h-12 w-full" />
              <div className="farm-skeleton h-12 w-full" />
            </div>
          ) : loadError ? (
            <div className="farm-card farm-card--centered" role="alert">
              <div className="farm-state-heading">
                <AlertTriangle className="farm-state-heading__icon" size={22} aria-hidden="true" focusable="false" />
                <h2 className="farm-card__heading">Không thể tải danh sách bè nuôi</h2>
              </div>
              <p className="farm-copy">{loadError}</p>
              <button
                type="button"
                className="farm-btn farm-btn--navy"
                onClick={() => setReloadTick((tick) => tick + 1)}
              >
                Thử lại
              </button>
            </div>
          ) : rafts.length === 0 ? (
            <div className="farm-card farm-card--centered">
              {hasActiveFilters ? (
                <>
                  <div className="farm-state-heading">
                    <Waves className="farm-state-heading__icon" size={22} aria-hidden="true" focusable="false" />
                    <h2 className="farm-card__heading">
                      Không tìm thấy bè nuôi phù hợp với bộ lọc hiện tại
                    </h2>
                  </div>
                  <button
                    type="button"
                    className="farm-btn farm-btn--secondary"
                    onClick={clearFilters}
                  >
                    Xóa bộ lọc
                  </button>
                </>
              ) : (
                <>
                  <div className="farm-state-heading">
                    <Waves className="farm-state-heading__icon" size={22} aria-hidden="true" focusable="false" />
                    <h2 className="farm-card__heading">Chưa có bè nuôi nào được khai báo</h2>
                  </div>
                  <p className="farm-copy">
                    Thêm bè nuôi đầu tiên để gắn vị trí khu vực cho các tin đăng nguồn cung của hộ.
                  </p>
                  <button
                    type="button"
                    className="farm-btn farm-btn--primary"
                    onClick={openCreateModal}
                  >
                    <Plus size={18} aria-hidden="true" focusable="false" />
                    <span>Thêm bè nuôi đầu tiên</span>
                  </button>
                </>
              )}
            </div>
          ) : (
            <>
              <div className="farm-table-wrap">
                <table className="farm-table">
                  <thead>
                    <tr>
                      <th scope="col">Mã bè</th>
                      <th scope="col">Tên bè</th>
                      <th scope="col">Khu vực</th>
                      <th scope="col">Riêng tư vị trí</th>
                      <th scope="col">Trạng thái</th>
                      <th scope="col">Ghi chú</th>
                      <th scope="col">Thao tác</th>
                    </tr>
                  </thead>
                  <tbody>
                    {rafts.map((raft) => {
                      const statusMeta = RAFT_STATUS_META[raft.status] || RAFT_STATUS_META.inactive
                      const isActive = raft.status === 'active'
                      return (
                        <tr key={raft.id}>
                          <td className="farm-table__code">{raft.code}</td>
                          <td>{raft.name || '—'}</td>
                          <td>{raft.area?.name || '—'}</td>
                          <td>
                            <StatusBadge
                              label={LOCATION_PRIVACY_META.label}
                              tone={LOCATION_PRIVACY_META.tone}
                              icon={LOCATION_PRIVACY_META.icon}
                            />
                            {hasCoordinates(raft) ? (
                              <p className="farm-table__subnote">Đã lưu tọa độ riêng tư</p>
                            ) : null}
                          </td>
                          <td>
                            <StatusBadge
                              label={statusMeta.label}
                              tone={statusMeta.tone}
                              icon={statusMeta.icon}
                            />
                          </td>
                          <td>
                            <span className="farm-table__note">{raft.note || '—'}</span>
                          </td>
                          <td>
                            <div className="farm-table__actions">
                              <button
                                type="button"
                                className="farm-btn farm-btn--secondary farm-btn--compact"
                                onClick={() => openEditModal(raft)}
                              >
                                Sửa
                              </button>
                              <button
                                type="button"
                                className={
                                  isActive
                                    ? 'farm-btn farm-btn--navy farm-btn--compact'
                                    : 'farm-btn farm-btn--primary farm-btn--compact'
                                }
                                onClick={() => {
                                  setToggleError('')
                                  setTogglingRaft(raft)
                                }}
                              >
                                {isActive ? 'Ngừng sử dụng' : 'Kích hoạt lại'}
                              </button>
                            </div>
                          </td>
                        </tr>
                      )
                    })}
                  </tbody>
                </table>
              </div>

              <ul className="farm-card-list" aria-label="Danh sách bè nuôi">
                {rafts.map((raft) => {
                  const statusMeta = RAFT_STATUS_META[raft.status] || RAFT_STATUS_META.inactive
                  const isActive = raft.status === 'active'
                  return (
                    <li key={raft.id} className="farm-raft-card">
                      <div className="farm-raft-card__top">
                        <span className="farm-table__code">{raft.code}</span>
                        <StatusBadge
                          label={statusMeta.label}
                          tone={statusMeta.tone}
                          icon={statusMeta.icon}
                        />
                      </div>

                      {raft.name ? <p className="farm-copy">{raft.name}</p> : null}

                      <div className="farm-raft-card__row">
                        <MapPin size={16} aria-hidden="true" focusable="false" />
                        <span>{raft.area?.name || '—'}</span>
                      </div>

                      <div>
                        <StatusBadge
                          label={LOCATION_PRIVACY_META.label}
                          tone={LOCATION_PRIVACY_META.tone}
                          icon={LOCATION_PRIVACY_META.icon}
                        />
                        {hasCoordinates(raft) ? (
                          <p className="farm-table__subnote">Đã lưu tọa độ riêng tư</p>
                        ) : null}
                      </div>

                      {raft.note ? <p className="farm-copy">{raft.note}</p> : null}

                      <div className="farm-raft-card__footer">
                        <button
                          type="button"
                          className="farm-btn farm-btn--secondary farm-btn--compact"
                          onClick={() => openEditModal(raft)}
                        >
                          Sửa
                        </button>
                        <button
                          type="button"
                          className={
                            isActive
                              ? 'farm-btn farm-btn--navy farm-btn--compact'
                              : 'farm-btn farm-btn--primary farm-btn--compact'
                          }
                          onClick={() => {
                            setToggleError('')
                            setTogglingRaft(raft)
                          }}
                        >
                          {isActive ? 'Ngừng sử dụng' : 'Kích hoạt lại'}
                        </button>
                      </div>
                    </li>
                  )
                })}
              </ul>

              {meta.last_page > 1 ? (
                <div className="farm-pagination" role="navigation" aria-label="Phân trang bè nuôi">
                  <p className="farm-pagination__info">
                    Trang {meta.current_page} / {meta.last_page} · Tổng {meta.total} bè
                  </p>
                  <div className="farm-pagination__controls">
                    <button
                      type="button"
                      className="farm-btn farm-btn--secondary farm-btn--compact"
                      disabled={meta.current_page <= 1}
                      onClick={() => setPage((p) => Math.max(1, p - 1))}
                    >
                      Trước
                    </button>
                    <button
                      type="button"
                      className="farm-btn farm-btn--secondary farm-btn--compact"
                      disabled={meta.current_page >= meta.last_page}
                      onClick={() => setPage((p) => Math.min(meta.last_page, p + 1))}
                    >
                      Sau
                    </button>
                  </div>
                </div>
              ) : null}
            </>
          )}
        </div>
      )}

      <RaftFormModal
        isOpen={isFormOpen}
        raft={editingRaft}
        areas={areas}
        onClose={() => {
          setIsFormOpen(false)
          setEditingRaft(null)
        }}
        onSubmit={handleSaveRaft}
      />

      <RaftToggleStatusModal
        raft={togglingRaft}
        isSubmitting={isToggling}
        errorMessage={toggleError}
        onClose={() => {
          setTogglingRaft(null)
          setToggleError('')
        }}
        onConfirm={handleConfirmToggle}
      />
    </FarmerWorkspaceLayout>
  )
}
