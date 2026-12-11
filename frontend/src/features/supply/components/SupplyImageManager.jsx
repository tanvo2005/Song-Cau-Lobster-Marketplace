import { useId, useState } from 'react'
import {
  AlertCircle,
  ArrowDown,
  ArrowUp,
  CheckCircle2,
  Star,
  Trash2,
  Upload,
} from 'lucide-react'
import { ApiError } from '../../../lib/httpClient'
import { StatusBadge } from '../../farm/components/StatusBadge'
import {
  deleteSupplyImage,
  updateSupplyImage,
  uploadSupplyImages,
} from '../api/supplyApi'
import {
  MODERATION_SENSITIVE_STATUSES,
  SUPPLY_LIMITS,
  validateSingleSupplyImage,
} from '../constants/supplyConstants'
import { SupplyActionConfirmModal } from './SupplyActionConfirmModal'

/**
 * Khu vực quản lý tối đa 8 ảnh tin đăng nguồn cung (upload JPG/PNG/WEBP, đặt ảnh bìa, đổi thứ tự bàn phím, xóa).
 * @param {{ listingId: number | string, listingStatus: string, images: Array<{ id: number, url: string, sort_order: number, is_cover: boolean }>, isReadOnly: boolean, onChanged: (notice: string) => void }} props
 */
export function SupplyImageManager({
  listingId,
  listingStatus,
  images,
  isReadOnly,
  onChanged,
}) {
  const inputId = useId()
  const [isDragging, setIsDragging] = useState(false)
  const [isUploading, setIsUploading] = useState(false)
  const [busyImageId, setBusyImageId] = useState(null)
  const [errorMessage, setErrorMessage] = useState('')
  const [noticeMessage, setNoticeMessage] = useState('')
  const [deletingImage, setDeletingImage] = useState(null)
  const [isDeleting, setIsDeleting] = useState(false)
  const [deleteError, setDeleteError] = useState('')

  const sortedImages = [...images].sort((a, b) =>
    a.sort_order !== b.sort_order ? a.sort_order - b.sort_order : a.id - b.id,
  )
  const remainingSlots = Math.max(0, SUPPLY_LIMITS.IMAGE_MAX_COUNT - sortedImages.length)
  const triggersReReview = MODERATION_SENSITIVE_STATUSES.has(listingStatus)

  const handleFilesSelected = async (fileList) => {
    const incoming = Array.from(fileList || [])
    if (incoming.length === 0 || isUploading || isReadOnly) {
      return
    }

    const validFiles = []
    for (const file of incoming) {
      const err = validateSingleSupplyImage(file)
      if (err) {
        setErrorMessage(err)
        return
      }
      validFiles.push(file)
    }

    if (validFiles.length > remainingSlots) {
      setErrorMessage(
        `Mỗi tin đăng chỉ được lưu tối đa ${SUPPLY_LIMITS.IMAGE_MAX_COUNT} ảnh (hiện còn ${remainingSlots} chỗ trống).`,
      )
      return
    }

    setIsUploading(true)
    setErrorMessage('')
    setNoticeMessage('')

    try {
      const result = await uploadSupplyImages(listingId, validFiles)
      setNoticeMessage(result.message)
      onChanged(result.message)
    } catch (error) {
      if (error instanceof ApiError && error.status === 429) {
        setErrorMessage(
          error.message || 'Bạn đã tải ảnh lên quá nhiều lần. Vui lòng thử lại sau ít phút.',
        )
      } else {
        setErrorMessage(
          error instanceof ApiError ? error.message : 'Không thể tải ảnh lên. Vui lòng thử lại.',
        )
      }
    } finally {
      setIsUploading(false)
    }
  }

  const handleSetCover = async (image) => {
    if (busyImageId !== null || isReadOnly || image.is_cover) {
      return
    }

    setBusyImageId(image.id)
    setErrorMessage('')
    setNoticeMessage('')

    try {
      const result = await updateSupplyImage(listingId, image.id, { is_cover: true })
      setNoticeMessage(result.message)
      onChanged(result.message)
    } catch (error) {
      setErrorMessage(
        error instanceof ApiError ? error.message : 'Không thể đổi ảnh bìa. Vui lòng thử lại.',
      )
    } finally {
      setBusyImageId(null)
    }
  }

  const handleMove = async (index, direction) => {
    const targetIndex = index + direction
    if (
      busyImageId !== null ||
      isReadOnly ||
      targetIndex < 0 ||
      targetIndex >= sortedImages.length
    ) {
      return
    }

    const current = sortedImages[index]
    const neighbor = sortedImages[targetIndex]
    const nextCurrentOrder = neighbor.sort_order === current.sort_order ? targetIndex : neighbor.sort_order
    const nextNeighborOrder = neighbor.sort_order === current.sort_order ? index : current.sort_order

    setBusyImageId(current.id)
    setErrorMessage('')
    setNoticeMessage('')

    try {
      await updateSupplyImage(listingId, current.id, { sort_order: nextCurrentOrder })
      await updateSupplyImage(listingId, neighbor.id, { sort_order: nextNeighborOrder })
      const msg = 'Đã cập nhật thứ tự ảnh tin đăng.'
      setNoticeMessage(msg)
      onChanged(msg)
    } catch (error) {
      setErrorMessage(
        error instanceof ApiError ? error.message : 'Không thể đổi thứ tự ảnh. Vui lòng thử lại.',
      )
    } finally {
      setBusyImageId(null)
    }
  }

  const handleConfirmDelete = async () => {
    if (!deletingImage || isDeleting) {
      return
    }

    setIsDeleting(true)
    setDeleteError('')

    try {
      const result = await deleteSupplyImage(listingId, deletingImage.id)
      setDeletingImage(null)
      setNoticeMessage(result.message)
      onChanged(result.message)
    } catch (error) {
      setDeleteError(
        error instanceof ApiError ? error.message : 'Không thể xóa ảnh tin đăng. Vui lòng thử lại.',
      )
    } finally {
      setIsDeleting(false)
    }
  }

  return (
    <section className="farm-card farm-stack" aria-labelledby="supply-images-heading">
      <div className="verif-status-top">
        <h2 id="supply-images-heading" className="farm-card__heading">
          Hình ảnh tin đăng ({sortedImages.length}/{SUPPLY_LIMITS.IMAGE_MAX_COUNT})
        </h2>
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

      {errorMessage ? (
        <div className="farm-notice farm-notice--danger" role="alert">
          <AlertCircle
            className="farm-notice__icon"
            size={18}
            aria-hidden="true"
            focusable="false"
          />
          <span>{errorMessage}</span>
        </div>
      ) : null}

      {!isReadOnly ? (
        <label
          htmlFor={inputId}
          className={`verif-dropzone${isDragging ? ' verif-dropzone--dragging' : ''}${
            isUploading || remainingSlots === 0 ? ' verif-dropzone--disabled' : ''
          }`}
          onDragOver={(event) => {
            event.preventDefault()
            if (!isUploading && remainingSlots > 0) {
              setIsDragging(true)
            }
          }}
          onDragLeave={() => setIsDragging(false)}
          onDrop={(event) => {
            event.preventDefault()
            setIsDragging(false)
            handleFilesSelected(event.dataTransfer?.files)
          }}
        >
          <input
            id={inputId}
            type="file"
            multiple
            accept={SUPPLY_LIMITS.IMAGE_ACCEPT_ATTR}
            className="sr-only"
            disabled={isUploading || remainingSlots === 0}
            aria-describedby={`${inputId}-hint`}
            onChange={(event) => {
              handleFilesSelected(event.target.files)
              event.target.value = ''
            }}
          />
          <span className="farm-btn farm-btn--secondary">
            <Upload size={18} aria-hidden="true" focusable="false" />
            <span>{isUploading ? 'Đang tải ảnh lên...' : 'Chọn ảnh tin đăng'}</span>
          </span>
          <span id={`${inputId}-hint`} className="verif-dropzone__hint">
            Chấp nhận JPG, PNG hoặc WEBP · Tối đa 5&nbsp;MB/ảnh · Còn lại {remainingSlots}/
            {SUPPLY_LIMITS.IMAGE_MAX_COUNT} ảnh
          </span>
        </label>
      ) : null}

      {sortedImages.length === 0 ? (
        <p className="farm-copy">Tin đăng chưa có hình ảnh nào.</p>
      ) : (
        <ul className="supply-image-grid" aria-label="Danh sách ảnh tin đăng">
          {sortedImages.map((img, index) => {
            const isBusy = busyImageId === img.id
            return (
              <li
                key={img.id}
                data-testid={`supply-image-${img.id}`}
                className="supply-image-item"
              >
                <div className="supply-image-item__frame">
                  <img
                    src={img.url}
                    alt={`Ảnh nguồn cung số ${index + 1}${img.is_cover ? ' (ảnh bìa)' : ''}`}
                    loading="lazy"
                  />
                </div>

                <div className="supply-image-item__meta">
                  <p className="supply-image-item__order">Ảnh #{index + 1}</p>
                  {img.is_cover ? (
                    <StatusBadge label="Ảnh bìa" tone="success" icon="checkCircle" />
                  ) : null}
                </div>

                {!isReadOnly ? (
                  <div className="supply-image-item__controls">
                    {!img.is_cover ? (
                      <button
                        type="button"
                        className="farm-btn farm-btn--secondary farm-btn--compact"
                        disabled={isBusy || busyImageId !== null}
                        onClick={() => handleSetCover(img)}
                      >
                        <Star size={15} aria-hidden="true" focusable="false" />
                        <span>Đặt làm ảnh bìa</span>
                      </button>
                    ) : null}

                    <button
                      type="button"
                      className="farm-icon-btn"
                      aria-label={`Di chuyển ảnh ${index + 1} lên`}
                      disabled={index === 0 || busyImageId !== null}
                      onClick={() => handleMove(index, -1)}
                    >
                      <ArrowUp size={16} aria-hidden="true" focusable="false" />
                    </button>

                    <button
                      type="button"
                      className="farm-icon-btn"
                      aria-label={`Di chuyển ảnh ${index + 1} xuống`}
                      disabled={index === sortedImages.length - 1 || busyImageId !== null}
                      onClick={() => handleMove(index, 1)}
                    >
                      <ArrowDown size={16} aria-hidden="true" focusable="false" />
                    </button>

                    <button
                      type="button"
                      className="farm-icon-btn"
                      aria-label={`Xóa ảnh ${index + 1}`}
                      disabled={busyImageId !== null}
                      onClick={() => {
                        setDeleteError('')
                        setDeletingImage(img)
                      }}
                    >
                      <Trash2 size={16} aria-hidden="true" focusable="false" />
                    </button>
                  </div>
                ) : null}
              </li>
            )
          })}
        </ul>
      )}

      <SupplyActionConfirmModal
        isOpen={Boolean(deletingImage)}
        title="Xóa ảnh tin đăng?"
        description="Ảnh bị xóa sẽ không thể khôi phục. Nếu đây là ảnh bìa, hệ thống sẽ tự chọn ảnh kế tiếp làm ảnh bìa."
        warningText={
          triggersReReview
            ? 'Thay đổi hình ảnh trên tin đang mở hoặc tạm hết sẽ chuyển tin về trạng thái Chờ duyệt để quản trị viên kiểm tra lại.'
            : ''
        }
        confirmLabel="Xác nhận xóa ảnh"
        confirmVariant="navy"
        isSubmitting={isDeleting}
        errorMessage={deleteError}
        onClose={() => {
          setDeletingImage(null)
          setDeleteError('')
        }}
        onConfirm={handleConfirmDelete}
      />
    </section>
  )
}
