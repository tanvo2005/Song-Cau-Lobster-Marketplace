import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { AlertCircle, AlertTriangle, Anchor, ArrowLeft, Info } from 'lucide-react'
import { AUTH_MESSAGES } from '../../../constants/auth'
import { ApiError } from '../../../lib/httpClient'
import { FarmerWorkspaceLayout } from '../../farm/components/FarmerWorkspaceLayout'
import { StatusBadge } from '../../farm/components/StatusBadge'
import {
  closeSupplyListing,
  createSupplyListing,
  deleteSupplyListing,
  fetchActiveOwnedRafts,
  fetchLobsterSpecies,
  fetchOwnedSupplyListing,
  fetchSizeGrades,
  markSupplyListingSoldOut,
  reopenSupplyListing,
  submitSupplyListing,
  updateSupplyListing,
} from '../api/supplyApi'
import { SupplyActionConfirmModal } from '../components/SupplyActionConfirmModal'
import { SupplyImageManager } from '../components/SupplyImageManager'
import { SupplyListingForm } from '../components/SupplyListingForm'
import { SupplyQuantityModal } from '../components/SupplyQuantityModal'
import {
  CLOSABLE_SUPPLY_STATUSES,
  EDITABLE_SUPPLY_STATUSES,
  SUPPLY_STATUS_META,
  parseDecimalToMilli,
} from '../constants/supplyConstants'
import '../supply.css'

/**
 * Trang Tạo mới (/ho-nuoi/nguon-cung/tao-moi) & Chỉnh sửa (/ho-nuoi/nguon-cung/:id/chinh-sua) tin nguồn cung.
 * @param {{ mode: 'create' | 'edit' }} props
 */
export function SupplyListingEditorPage({ mode }) {
  const { id } = useParams()
  const navigate = useNavigate()
  const isEdit = mode === 'edit'

  const [species, setSpecies] = useState([])
  const [sizeGrades, setSizeGrades] = useState([])
  const [activeRafts, setActiveRafts] = useState([])
  const [listing, setListing] = useState(null)

  const [isLoading, setIsLoading] = useState(true)
  const [loadError, setLoadError] = useState('')
  const [requiresFarmProfile, setRequiresFarmProfile] = useState(false)
  const [successMessage, setSuccessMessage] = useState('')
  const [reloadTick, setReloadTick] = useState(0)

  const [reopenModalOpen, setReopenModalOpen] = useState(false)
  const [isReopenSubmitting, setIsReopenSubmitting] = useState(false)

  /** @type {['submit' | 'mark_sold_out' | 'close' | 'delete' | null, Function]} */
  const [confirmType, setConfirmType] = useState(null)
  const [isActionSubmitting, setIsActionSubmitting] = useState(false)
  const [actionError, setActionError] = useState('')

  const loadEditorData = useCallback(
    async (signal) => {
      setIsLoading(true)
      setLoadError('')

      try {
        const requests = [
          fetchLobsterSpecies({ signal }),
          fetchSizeGrades({ signal }),
          fetchActiveOwnedRafts({ signal }),
        ]
        if (isEdit && id) {
          requests.push(fetchOwnedSupplyListing(id, { signal }))
        }

        const results = await Promise.allSettled(requests)
        if (signal?.aborted) {
          return
        }

        const [speciesRes, gradesRes, raftsRes, listingRes] = results

        for (const res of [speciesRes, gradesRes]) {
          if (res.status === 'rejected') {
            if (res.reason?.name === 'AbortError') return
            setLoadError(res.reason instanceof ApiError ? res.reason.message : AUTH_MESSAGES.unknownError)
            return
          }
        }

        setSpecies(speciesRes.value)
        setSizeGrades(gradesRes.value)

        if (raftsRes.status === 'rejected') {
          if (raftsRes.reason?.name === 'AbortError') return
          if (raftsRes.reason instanceof ApiError && raftsRes.reason.status === 409) {
            setRequiresFarmProfile(true)
            setListing(null)
            return
          }
          setActiveRafts([])
        } else {
          setActiveRafts(raftsRes.value)
        }

        if (isEdit && listingRes) {
          if (listingRes.status === 'rejected') {
            if (listingRes.reason?.name === 'AbortError') return
            if (listingRes.reason instanceof ApiError && listingRes.reason.status === 409) {
              setRequiresFarmProfile(true)
              setListing(null)
              return
            }
            setLoadError(
              listingRes.reason instanceof ApiError
                ? listingRes.reason.message
                : AUTH_MESSAGES.unknownError,
            )
            return
          }
          setListing(listingRes.value)
        } else {
          setListing(null)
        }

        setRequiresFarmProfile(false)
      } finally {
        if (!signal?.aborted) {
          setIsLoading(false)
        }
      }
    },
    [isEdit, id],
  )

  useEffect(() => {
    const controller = new AbortController()
    loadEditorData(controller.signal)
    return () => controller.abort()
  }, [loadEditorData, reloadTick])

  const handleFormSubmit = async (payload) => {
    if (!isEdit) {
      try {
        const result = await createSupplyListing(payload)
        if (result.listing?.id) {
          navigate(`/ho-nuoi/nguon-cung/${result.listing.id}/chinh-sua`, { replace: true })
        }
      } catch (error) {
        if (error instanceof ApiError && error.status === 409) {
          setRequiresFarmProfile(true)
          return
        }
        throw error
      }
      return
    }

    const result = await updateSupplyListing(id, payload)
    if (result.listing) {
      setListing(result.listing)
    } else {
      setReloadTick((tick) => tick + 1)
    }
    setSuccessMessage(result.message)
  }

  const handleConfirmAction = async () => {
    if (!confirmType || !listing || isActionSubmitting) {
      return
    }
    setIsActionSubmitting(true)
    setActionError('')

    try {
      if (confirmType === 'delete') {
        await deleteSupplyListing(listing.id)
        setConfirmType(null)
        navigate('/ho-nuoi/nguon-cung', { replace: true })
        return
      }

      let result
      if (confirmType === 'submit') {
        result = await submitSupplyListing(listing.id)
      } else if (confirmType === 'mark_sold_out') {
        result = await markSupplyListingSoldOut(listing.id)
      } else {
        result = await closeSupplyListing(listing.id)
      }

      setConfirmType(null)
      if (result.listing) {
        setListing(result.listing)
      } else {
        setReloadTick((tick) => tick + 1)
      }
      setSuccessMessage(result.message)
    } catch (error) {
      setActionError(error instanceof ApiError ? error.message : AUTH_MESSAGES.unknownError)
    } finally {
      setIsActionSubmitting(false)
    }
  }

  const handleReopenSubmit = async (payload) => {
    if (!listing || isReopenSubmitting) {
      return
    }
    setIsReopenSubmitting(true)
    try {
      const result = await reopenSupplyListing(listing.id, payload)
      setReopenModalOpen(false)
      if (result.listing) {
        setListing(result.listing)
      } else {
        setReloadTick((tick) => tick + 1)
      }
      setSuccessMessage(result.message)
    } finally {
      setIsReopenSubmitting(false)
    }
  }

  const status = String(listing?.status || 'draft')
  const statusMeta = SUPPLY_STATUS_META[status] || SUPPLY_STATUS_META.draft
  const isReadOnly = isEdit && !EDITABLE_SUPPLY_STATUSES.has(status)
  const availableMilli = parseDecimalToMilli(String(listing?.available_quantity_kg || '0'))
  const canSubmit =
    isEdit &&
    (status === 'draft' || status === 'rejected') &&
    availableMilli !== null &&
    availableMilli > 0n
  const canClose = isEdit && CLOSABLE_SUPPLY_STATUSES.has(status)

  const confirmDialogConfig =
    confirmType === 'submit'
      ? {
          title: 'Gửi duyệt tin nguồn cung?',
          description: 'Tin đăng sẽ chuyển sang trạng thái Chờ duyệt để quản trị viên xem xét.',
          warningText: '',
          confirmLabel: 'Xác nhận gửi duyệt',
        }
      : confirmType === 'mark_sold_out'
        ? {
            title: 'Đánh dấu tin tạm hết hàng?',
            description: 'Tin đăng sẽ tạm ẩn khỏi danh sách đang mở bán cho đến khi bạn mở lại.',
            warningText: '',
            confirmLabel: 'Xác nhận tạm hết',
          }
        : confirmType === 'close'
          ? {
              title: 'Kết thúc tin nguồn cung?',
              description: 'Bạn có chắc muốn kết thúc tin đăng này?',
              warningText: 'Tin ở trạng thái Đã kết thúc không thể sửa hoặc mở bán lại.',
              confirmLabel: 'Xác nhận kết thúc',
            }
          : confirmType === 'delete'
            ? {
                title: 'Xóa bản nháp tin nguồn cung?',
                description: 'Bản nháp này sẽ bị xóa khỏi danh sách tin đăng của bạn.',
                warningText: '',
                confirmLabel: 'Xác nhận xóa',
              }
            : null

  return (
    <FarmerWorkspaceLayout
      activeNavId="supply"
      breadcrumbLabel={isEdit ? 'Chỉnh sửa tin nguồn cung' : 'Tạo tin nguồn cung'}
      pageTitle={isEdit ? 'Chỉnh sửa tin nguồn cung' : 'Tạo tin nguồn cung mới'}
      pageSubtitle={
        isEdit
          ? 'Cập nhật thông tin nguồn cung, hình ảnh thực tế và điều chỉnh trạng thái mở bán.'
          : 'Tạo bản nháp tin đăng nguồn cung tôm hùm Sông Cầu, sau đó tải ảnh và gửi duyệt.'
      }
      headerAction={
        <Link to="/ho-nuoi/nguon-cung" className="farm-btn farm-btn--secondary farm-btn--compact">
          <ArrowLeft size={16} aria-hidden="true" focusable="false" />
          <span>Quay lại danh sách</span>
        </Link>
      }
    >
      {isLoading ? (
        <div
          className="farm-stack"
          role="status"
          aria-live="polite"
          aria-label="Đang tải biểu mẫu tin nguồn cung"
        >
          <span className="sr-only">Đang tải biểu mẫu tin nguồn cung...</span>
          <div className="farm-card farm-form-grid farm-form-grid--two">
            <div className="farm-skeleton h-11 farm-form-grid__full" />
            <div className="farm-skeleton h-11" />
            <div className="farm-skeleton h-11" />
            <div className="farm-skeleton h-11" />
            <div className="farm-skeleton h-11" />
          </div>
        </div>
      ) : requiresFarmProfile ? (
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
            Bạn cần hoàn tất hồ sơ hộ nuôi trước khi tạo hoặc chỉnh sửa tin đăng nguồn cung.
          </p>
          <Link to="/ho-nuoi/ho-so-ho-nuoi" className="farm-btn farm-btn--primary">
            Khai báo hồ sơ hộ nuôi ngay
          </Link>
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
            <h2 className="farm-card__heading">Không thể tải tin đăng nguồn cung</h2>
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
      ) : (
        <div className="verif-sections">
          {isEdit && listing ? (
            <div className="supply-editor-bar">
              <div className="supply-editor-bar__meta">
                <StatusBadge
                  label={statusMeta.label}
                  tone={statusMeta.tone}
                  icon={statusMeta.icon}
                />
                {listing.area?.name ? (
                  <span className="farm-copy">Khu vực: {listing.area.name}</span>
                ) : null}
              </div>

              <div className="supply-editor-bar__actions">
                {canSubmit ? (
                  <button
                    type="button"
                    className="farm-btn farm-btn--navy farm-btn--compact"
                    onClick={() => {
                      setActionError('')
                      setConfirmType('submit')
                    }}
                  >
                    {status === 'rejected' ? 'Gửi duyệt lại' : 'Gửi duyệt'}
                  </button>
                ) : null}

                {status === 'open' ? (
                  <button
                    type="button"
                    className="farm-btn farm-btn--secondary farm-btn--compact"
                    onClick={() => {
                      setActionError('')
                      setConfirmType('mark_sold_out')
                    }}
                  >
                    Đánh dấu tạm hết
                  </button>
                ) : null}

                {status === 'sold_out' ? (
                  <button
                    type="button"
                    className="farm-btn farm-btn--navy farm-btn--compact"
                    onClick={() => setReopenModalOpen(true)}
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
                      setConfirmType('close')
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
                      setConfirmType('delete')
                    }}
                  >
                    Xóa bản nháp
                  </button>
                ) : null}
              </div>
            </div>
          ) : null}

          {isEdit &&
          status === 'rejected' &&
          typeof listing?.rejected_reason === 'string' &&
          listing.rejected_reason.trim() !== '' ? (
            <div className="farm-notice farm-notice--danger">
              <AlertCircle
                className="farm-notice__icon"
                size={18}
                aria-hidden="true"
                focusable="false"
              />
              <div className="verif-reject-body">
                <p className="verif-reject-body__title">Lý do bị từ chối từ quản trị viên</p>
                <p className="verif-reject-body__text">{listing.rejected_reason}</p>
              </div>
            </div>
          ) : null}

          <SupplyListingForm
            mode={mode}
            initialListing={listing}
            isReadOnly={isReadOnly}
            species={species}
            sizeGrades={sizeGrades}
            activeRafts={activeRafts}
            onSubmit={handleFormSubmit}
            successMessage={successMessage}
            onClearSuccess={() => setSuccessMessage('')}
          />

          {isEdit && listing ? (
            <SupplyImageManager
              listingId={listing.id}
              listingStatus={status}
              images={Array.isArray(listing.images) ? listing.images : []}
              isReadOnly={isReadOnly}
              onChanged={(msg) => {
                setSuccessMessage(msg)
                setReloadTick((tick) => tick + 1)
              }}
            />
          ) : (
            <div className="farm-notice farm-notice--mint">
              <Info className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
              <span>
                Sau khi nhấn <strong>Lưu tin nháp</strong>, hệ thống sẽ chuyển ngay sang màn hình
                chỉnh sửa để bạn tải tối đa 8 ảnh thực tế và gửi quản trị viên duyệt.
              </span>
            </div>
          )}
        </div>
      )}

      <SupplyQuantityModal
        listing={reopenModalOpen ? listing : null}
        mode="reopen"
        isSubmitting={isReopenSubmitting}
        onClose={() => setReopenModalOpen(false)}
        onSubmit={handleReopenSubmit}
      />

      <SupplyActionConfirmModal
        isOpen={Boolean(confirmType && confirmDialogConfig)}
        title={confirmDialogConfig?.title || ''}
        description={confirmDialogConfig?.description || ''}
        warningText={confirmDialogConfig?.warningText || ''}
        confirmLabel={confirmDialogConfig?.confirmLabel || 'Xác nhận'}
        confirmVariant="navy"
        isSubmitting={isActionSubmitting}
        errorMessage={actionError}
        onClose={() => {
          setConfirmType(null)
          setActionError('')
        }}
        onConfirm={handleConfirmAction}
      />
    </FarmerWorkspaceLayout>
  )
}
