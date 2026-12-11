import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  AlertCircle,
  AlertTriangle,
  Anchor,
  Calendar,
  CheckCircle2,
  MapPin,
  Package,
  Plus,
  Scale,
} from 'lucide-react'
import { AUTH_MESSAGES } from '../../../constants/auth'
import { ApiError } from '../../../lib/httpClient'
import { FarmerWorkspaceLayout } from '../../farm/components/FarmerWorkspaceLayout'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { formatVietnameseDate } from '../../farm/constants/farmConstants'
import {
  closeSupplyListing,
  deleteSupplyListing,
  fetchLobsterSpecies,
  fetchOwnedSupplyListings,
  markSupplyListingSoldOut,
  reopenSupplyListing,
  submitSupplyListing,
  updateSupplyListingQuantity,
} from '../api/supplyApi'
import { SupplyActionConfirmModal } from '../components/SupplyActionConfirmModal'
import { SupplyQuantityModal } from '../components/SupplyQuantityModal'
import {
  CLOSABLE_SUPPLY_STATUSES,
  EDITABLE_SUPPLY_STATUSES,
  QUANTITY_UPDATABLE_STATUSES,
  REFERENCE_PRICE_DISCLAIMER,
  SUPPLY_STATUS_FILTER_OPTIONS,
  SUPPLY_STATUS_META,
  formatQuantityKg,
  formatReferencePriceVnd,
  parseDecimalToMilli,
} from '../constants/supplyConstants'
import '../supply.css'

const PER_PAGE = 10

/**
 * Trang Danh sách Tin đăng Nguồn cung của Hộ nuôi (/ho-nuoi/nguon-cung).
 */
export function SupplyListingListPage() {
  const [speciesList, setSpeciesList] = useState([])
  const [speciesError, setSpeciesError] = useState('')
  const [speciesReloadTick, setSpeciesReloadTick] = useState(0)

  const [listings, setListings] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, per_page: PER_PAGE, total: 0 })
  const [statusFilter, setStatusFilter] = useState('')
  const [speciesFilter, setSpeciesFilter] = useState('')
  const [page, setPage] = useState(1)
  const [reloadTick, setReloadTick] = useState(0)

  const [isLoading, setIsLoading] = useState(true)
  const [loadError, setLoadError] = useState('')
  const [requiresFarmProfile, setRequiresFarmProfile] = useState(false)
  const [noticeMessage, setNoticeMessage] = useState('')

  /** @type {[{ listing: Record<string, unknown>, mode: 'quantity' | 'reopen' } | null, Function]} */
  const [qtyModal, setQtyModal] = useState(null)
  const [isQtySubmitting, setIsQtySubmitting] = useState(false)

  /** @type {[{ type: 'submit' | 'mark_sold_out' | 'close' | 'delete', listing: Record<string, unknown> } | null, Function]} */
  const [confirmAction, setConfirmAction] = useState(null)
  const [isActionSubmitting, setIsActionSubmitting] = useState(false)
  const [actionError, setActionError] = useState('')

  useEffect(() => {
    const controller = new AbortController()
    setSpeciesError('')
    fetchLobsterSpecies({ signal: controller.signal })
      .then((list) => {
        if (!controller.signal.aborted) {
          setSpeciesList(list)
        }
      })
      .catch((error) => {
        if (controller.signal.aborted || error?.name === 'AbortError') {
          return
        }
        setSpeciesError(
          error instanceof ApiError
            ? error.message
            : 'Không thể tải danh mục loài tôm hùm. Vui lòng thử lại.',
        )
      })
    return () => controller.abort()
  }, [speciesReloadTick])

  const loadListings = useCallback(
    async (signal) => {
      setIsLoading(true)
      setLoadError('')

      try {
        const result = await fetchOwnedSupplyListings({
          status: statusFilter,
          speciesId: speciesFilter,
          page,
          perPage: PER_PAGE,
          signal,
        })

        if (signal?.aborted) {
          return
        }

        setRequiresFarmProfile(false)
        setListings(result.items)
        setMeta(result.meta)
      } catch (error) {
        if (error?.name === 'AbortError') {
          return
        }

        if (error instanceof ApiError && error.status === 409) {
          setRequiresFarmProfile(true)
          setListings([])
          return
        }

        setLoadError(error instanceof ApiError ? error.message : AUTH_MESSAGES.unknownError)
      } finally {
        if (!signal?.aborted) {
          setIsLoading(false)
        }
      }
    },
    [statusFilter, speciesFilter, page],
  )

  useEffect(() => {
    const controller = new AbortController()
    loadListings(controller.signal)
    return () => controller.abort()
  }, [loadListings, reloadTick])

  const hasActiveFilters = statusFilter !== '' || speciesFilter !== ''

  const clearFilters = () => {
    setStatusFilter('')
    setSpeciesFilter('')
    setPage(1)
  }

  const handleQuantitySubmit = async (payload) => {
    if (!qtyModal || isQtySubmitting) {
      return
    }
    setIsQtySubmitting(true)
    try {
      const result =
        qtyModal.mode === 'reopen'
          ? await reopenSupplyListing(qtyModal.listing.id, payload)
          : await updateSupplyListingQuantity(qtyModal.listing.id, payload)
      setQtyModal(null)
      setNoticeMessage(result.message)
      setReloadTick((tick) => tick + 1)
    } finally {
      setIsQtySubmitting(false)
    }
  }

  const handleConfirmAction = async () => {
    if (!confirmAction || isActionSubmitting) {
      return
    }
    setIsActionSubmitting(true)
    setActionError('')

    try {
      let result
      const { type, listing } = confirmAction
      if (type === 'submit') {
        result = await submitSupplyListing(listing.id)
      } else if (type === 'mark_sold_out') {
        result = await markSupplyListingSoldOut(listing.id)
      } else if (type === 'close') {
        result = await closeSupplyListing(listing.id)
      } else {
        result = await deleteSupplyListing(listing.id)
      }
      setConfirmAction(null)
      setNoticeMessage(result.message)
      setReloadTick((tick) => tick + 1)
    } catch (error) {
      setActionError(error instanceof ApiError ? error.message : AUTH_MESSAGES.unknownError)
    } finally {
      setIsActionSubmitting(false)
    }
  }

  const getConfirmModalConfig = () => {
    if (!confirmAction) {
      return null
    }
    const titleText = String(confirmAction.listing.title || '')
    if (confirmAction.type === 'submit') {
      return {
        title: 'Gửi duyệt tin nguồn cung?',
        description: `Tin "${titleText}" sẽ được chuyển sang trạng thái Chờ duyệt để quản trị viên xem xét trước khi hiển thị công khai.`,
        warningText: '',
        confirmLabel: 'Xác nhận gửi duyệt',
      }
    }
    if (confirmAction.type === 'mark_sold_out') {
      return {
        title: 'Đánh dấu tin tạm hết hàng?',
        description: `Tin "${titleText}" sẽ chuyển sang Tạm hết và tạm ẩn khỏi danh sách đang mở bán.`,
        warningText: '',
        confirmLabel: 'Xác nhận tạm hết',
      }
    }
    if (confirmAction.type === 'close') {
      return {
        title: 'Kết thúc tin nguồn cung?',
        description: `Bạn có chắc muốn kết thúc tin "${titleText}"?`,
        warningText:
          'Trạng thái Đã kết thúc là trạng thái cuối cùng, không thể chỉnh sửa hoặc mở bán lại.',
        confirmLabel: 'Xác nhận kết thúc',
      }
    }
    return {
      title: 'Xóa bản nháp tin nguồn cung?',
      description: `Bản nháp "${titleText}" sẽ được xóa khỏi danh sách tin đăng của bạn.`,
      warningText: 'Chỉ tin ở trạng thái Bản nháp mới được phép xóa.',
      confirmLabel: 'Xác nhận xóa',
    }
  }

  const confirmConfig = getConfirmModalConfig()

  return (
    <FarmerWorkspaceLayout
      activeNavId="supply"
      breadcrumbLabel="Tin đăng nguồn cung"
      pageTitle="Tin đăng nguồn cung"
      pageSubtitle="Quản lý các lô tôm hùm dự kiến xuất bán, hình ảnh, sản lượng còn lại và trạng thái kiểm duyệt."
    >
      {requiresFarmProfile ? (
        <div className="farm-card farm-card--centered">
          <div className="farm-state-heading">
            <Anchor
              className="farm-state-heading__icon"
              size={22}
              aria-hidden="true"
              focusable="false"
            />
            <h2 className="farm-card__heading">Cần khai báo hồ sơ hộ nuôi trước</h2>
          </div>
          <p className="farm-copy">
            Bạn cần hoàn tất hồ sơ hộ nuôi trước khi tạo và quản lý tin đăng nguồn cung.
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
                <label className="farm-field__label" htmlFor="supply-filter-status">
                  Lọc theo trạng thái
                </label>
                <select
                  id="supply-filter-status"
                  className="farm-input"
                  value={statusFilter}
                  onChange={(event) => {
                    setStatusFilter(event.target.value)
                    setPage(1)
                  }}
                >
                  {SUPPLY_STATUS_FILTER_OPTIONS.map((opt) => (
                    <option key={opt.value || 'all'} value={opt.value}>
                      {opt.label}
                    </option>
                  ))}
                </select>
              </div>

              <div className="farm-field farm-toolbar__control">
                <label className="farm-field__label" htmlFor="supply-filter-species">
                  Lọc theo loại tôm
                </label>
                <select
                  id="supply-filter-species"
                  className="farm-input"
                  value={speciesFilter}
                  onChange={(event) => {
                    setSpeciesFilter(event.target.value)
                    setPage(1)
                  }}
                >
                  <option value="">Tất cả loại tôm</option>
                  {speciesList.map((item) => (
                    <option key={item.id} value={String(item.id)}>
                      {item.name}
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

            <Link to="/ho-nuoi/nguon-cung/tao-moi" className="farm-btn farm-btn--primary shrink-0">
              <Plus size={18} aria-hidden="true" focusable="false" />
              <span>Tạo tin nguồn cung</span>
            </Link>
          </div>

          {speciesError ? (
            <div className="farm-notice farm-notice--danger farm-notice--with-action" role="alert">
              <div className="farm-notice__content">
                <AlertTriangle
                  className="farm-notice__icon"
                  size={18}
                  aria-hidden="true"
                  focusable="false"
                />
                <span>{speciesError}</span>
              </div>
              <button
                type="button"
                className="farm-btn farm-btn--secondary farm-btn--compact"
                onClick={() => setSpeciesReloadTick((tick) => tick + 1)}
              >
                Tải lại danh mục
              </button>
            </div>
          ) : null}

          <div className="farm-notice farm-notice--mint">
            <Scale className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
            <span>{REFERENCE_PRICE_DISCLAIMER}</span>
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
              className="farm-stack"
              role="status"
              aria-live="polite"
              aria-label="Đang tải danh sách tin đăng nguồn cung"
            >
              <span className="sr-only">Đang tải danh sách tin đăng nguồn cung...</span>
              <div className="farm-card farm-stack">
                <div className="farm-skeleton h-6 w-72" />
                <div className="farm-skeleton h-4 w-full" />
                <div className="farm-skeleton h-10 w-64" />
              </div>
              <div className="farm-card farm-stack">
                <div className="farm-skeleton h-6 w-64" />
                <div className="farm-skeleton h-4 w-full" />
              </div>
            </div>
          ) : loadError ? (
            <div className="farm-card farm-card--centered" role="alert">
              <div className="farm-state-heading">
                <AlertTriangle
                  className="farm-state-heading__icon"
                  size={22}
                  aria-hidden="true"
                  focusable="false"
                />
                <h2 className="farm-card__heading">Không thể tải danh sách tin đăng</h2>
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
          ) : listings.length === 0 ? (
            <div className="farm-card farm-card--centered">
              <div className="farm-state-heading">
                <Package
                  className="farm-state-heading__icon"
                  size={22}
                  aria-hidden="true"
                  focusable="false"
                />
                <h2 className="farm-card__heading">
                  {hasActiveFilters
                    ? 'Không tìm thấy tin đăng phù hợp bộ lọc'
                    : 'Chưa có tin đăng nguồn cung nào'}
                </h2>
              </div>
              {hasActiveFilters ? (
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary"
                  onClick={clearFilters}
                >
                  Xóa bộ lọc
                </button>
              ) : (
                <p className="farm-copy">
                  Bắt đầu tạo bản nháp nguồn cung tôm hùm Sông Cầu, bổ sung hình ảnh thực tế rồi gửi
                  quản trị viên duyệt.
                </p>
              )}
            </div>
          ) : (
            <>
              <ul className="supply-list" aria-label="Danh sách tin đăng nguồn cung">
                {listings.map((item) => {
                  const status = String(item.status || 'draft')
                  const statusMeta = SUPPLY_STATUS_META[status] || SUPPLY_STATUS_META.draft
                  const images = Array.isArray(item.images) ? item.images : []
                  const coverImage = images.find((img) => img.is_cover) || images[0] || null
                  const canEdit = EDITABLE_SUPPLY_STATUSES.has(status)
                  const canUpdateQty = QUANTITY_UPDATABLE_STATUSES.has(status)
                  const canClose = CLOSABLE_SUPPLY_STATUSES.has(status)
                  const availableMilli = parseDecimalToMilli(String(item.available_quantity_kg || '0'))
                  const canSubmit =
                    (status === 'draft' || status === 'rejected') &&
                    availableMilli !== null &&
                    availableMilli > 0n
                  const harvestText = formatVietnameseDate(item.expected_harvest_date)

                  return (
                    <li
                      key={item.id}
                      data-testid={`supply-item-${item.id}`}
                      className="supply-item"
                    >
                      <div className="supply-item__main">
                        <div className="supply-item__thumb" aria-hidden={coverImage ? undefined : 'true'}>
                          {coverImage ? (
                            <img
                              src={coverImage.url}
                              alt={`Ảnh bìa của ${item.title}`}
                              loading="lazy"
                            />
                          ) : (
                            <Package size={28} aria-hidden="true" focusable="false" />
                          )}
                        </div>

                        <div className="supply-item__body">
                          <div className="supply-item__head">
                            <h2 className="supply-item__title">{item.title}</h2>
                            <StatusBadge
                              label={statusMeta.label}
                              tone={statusMeta.tone}
                              icon={statusMeta.icon}
                            />
                          </div>

                          <ul className="supply-item__specs">
                            <li>
                              <span>{item.species?.name || '—'}</span>
                            </li>
                            <li>
                              <span>{item.size_grade?.name || '—'}</span>
                            </li>
                            <li>
                              <MapPin size={15} aria-hidden="true" focusable="false" />
                              <span>
                                {item.area?.name || '—'}
                                {item.raft?.code ? ` · Bè ${item.raft.code}` : ''}
                              </span>
                            </li>
                            {harvestText ? (
                              <li>
                                <Calendar size={15} aria-hidden="true" focusable="false" />
                                <span>Dự kiến {harvestText}</span>
                              </li>
                            ) : null}
                          </ul>

                          <div className="supply-item__metrics">
                            <span>
                              <span className="supply-item__metric-label">Còn lại / Dự kiến: </span>
                              <strong>
                                {formatQuantityKg(item.available_quantity_kg)} /{' '}
                                {formatQuantityKg(item.expected_quantity_kg)}
                              </strong>
                            </span>
                            <span>
                              <span className="supply-item__metric-label">Giá tham khảo: </span>
                              <strong>{formatReferencePriceVnd(item.reference_price)}</strong>
                            </span>
                          </div>

                          {status === 'rejected' &&
                          typeof item.rejected_reason === 'string' &&
                          item.rejected_reason.trim() !== '' ? (
                            <div className="farm-notice farm-notice--danger">
                              <AlertCircle
                                className="farm-notice__icon"
                                size={18}
                                aria-hidden="true"
                                focusable="false"
                              />
                              <div className="verif-reject-body">
                                <p className="verif-reject-body__title">Lý do bị từ chối</p>
                                <p className="verif-reject-body__text">{item.rejected_reason}</p>
                              </div>
                            </div>
                          ) : null}
                        </div>
                      </div>

                      <div className="supply-item__actions">
                        <Link
                          to={`/ho-nuoi/nguon-cung/${item.id}/chinh-sua`}
                          className="farm-btn farm-btn--secondary farm-btn--compact"
                        >
                          {canEdit ? 'Sửa & ảnh' : 'Xem chi tiết'}
                        </Link>

                        {canSubmit ? (
                          <button
                            type="button"
                            className="farm-btn farm-btn--navy farm-btn--compact"
                            onClick={() => {
                              setActionError('')
                              setConfirmAction({ type: 'submit', listing: item })
                            }}
                          >
                            {status === 'rejected' ? 'Gửi duyệt lại' : 'Gửi duyệt'}
                          </button>
                        ) : null}

                        {canUpdateQty ? (
                          <button
                            type="button"
                            className="farm-btn farm-btn--secondary farm-btn--compact"
                            onClick={() => setQtyModal({ listing: item, mode: 'quantity' })}
                          >
                            Cập nhật số lượng
                          </button>
                        ) : null}

                        {status === 'open' ? (
                          <button
                            type="button"
                            className="farm-btn farm-btn--secondary farm-btn--compact"
                            onClick={() => {
                              setActionError('')
                              setConfirmAction({ type: 'mark_sold_out', listing: item })
                            }}
                          >
                            Đánh dấu tạm hết
                          </button>
                        ) : null}

                        {status === 'sold_out' ? (
                          <button
                            type="button"
                            className="farm-btn farm-btn--navy farm-btn--compact"
                            onClick={() => setQtyModal({ listing: item, mode: 'reopen' })}
                          >
                            Mở bán lại
                          </button>
                        ) : null}

                        {canClose ? (
                          <button
                            type="button"
                            className="farm-btn farm-btn--secondary farm-btn--compact"
                            onClick={() => {
                              setActionError('')
                              setConfirmAction({ type: 'close', listing: item })
                            }}
                          >
                            Kết thúc tin
                          </button>
                        ) : null}

                        {status === 'draft' ? (
                          <button
                            type="button"
                            className="farm-btn farm-btn--secondary farm-btn--compact"
                            onClick={() => {
                              setActionError('')
                              setConfirmAction({ type: 'delete', listing: item })
                            }}
                          >
                            Xóa bản nháp
                          </button>
                        ) : null}
                      </div>
                    </li>
                  )
                })}
              </ul>

              {meta.last_page > 1 ? (
                <div className="farm-pagination" role="navigation" aria-label="Phân trang tin nguồn cung">
                  <p className="farm-pagination__info">
                    Trang {meta.current_page} / {meta.last_page} · Tổng {meta.total} tin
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

      <SupplyQuantityModal
        listing={qtyModal?.listing || null}
        mode={qtyModal?.mode || 'quantity'}
        isSubmitting={isQtySubmitting}
        onClose={() => setQtyModal(null)}
        onSubmit={handleQuantitySubmit}
      />

      <SupplyActionConfirmModal
        isOpen={Boolean(confirmAction && confirmConfig)}
        title={confirmConfig?.title || ''}
        description={confirmConfig?.description || ''}
        warningText={confirmConfig?.warningText || ''}
        confirmLabel={confirmConfig?.confirmLabel || 'Xác nhận'}
        confirmVariant="navy"
        isSubmitting={isActionSubmitting}
        errorMessage={actionError}
        onClose={() => {
          setConfirmAction(null)
          setActionError('')
        }}
        onConfirm={handleConfirmAction}
      />
    </FarmerWorkspaceLayout>
  )
}
