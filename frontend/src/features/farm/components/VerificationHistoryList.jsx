import { useState } from 'react'
import { Download, FileImage, FileText } from 'lucide-react'
import { ApiError } from '../../../lib/httpClient'
import { downloadVerificationDocument } from '../api/verificationApi'
import {
  DOC_TYPE_LABELS,
  VERIFICATION_REQUEST_STATUS_META,
  formatFileSize,
  formatVietnameseDateTime,
} from '../constants/farmConstants'
import { StatusBadge } from './StatusBadge'

/**
 * Lịch sử các lần gửi hồ sơ xác minh kèm tải tài liệu bảo mật dạng Blob URL có loading cục bộ.
 * @param {{ items: Array<Record<string, unknown>>, meta: { current_page: number, last_page: number, per_page: number, total: number }, onPageChange: (page: number) => void }} props
 */
export function VerificationHistoryList({ items, meta, onPageChange }) {
  /** @type {[Record<number, boolean>, Function]} */
  const [downloadingMap, setDownloadingMap] = useState({})
  /** @type {[Record<number, string>, Function]} */
  const [downloadErrors, setDownloadErrors] = useState({})

  const handleDownload = async (doc) => {
    const docId = Number(doc.id)
    if (!docId || downloadingMap[docId]) {
      return
    }

    setDownloadingMap((prev) => ({ ...prev, [docId]: true }))
    setDownloadErrors((prev) => {
      if (!prev[docId]) {
        return prev
      }
      const next = { ...prev }
      delete next[docId]
      return next
    })

    let objectUrl = null
    try {
      const blob = await downloadVerificationDocument(docId)
      objectUrl = URL.createObjectURL(blob)
      const anchor = document.createElement('a')
      anchor.href = objectUrl
      anchor.download = typeof doc.original_name === 'string' && doc.original_name.trim() !== ''
        ? doc.original_name
        : `tai-lieu-xac-minh-${docId}`
      document.body.appendChild(anchor)
      anchor.click()
      document.body.removeChild(anchor)
    } catch (error) {
      const message =
        error instanceof ApiError
          ? error.message
          : 'Không thể tải tài liệu xác minh. Vui lòng thử lại.'
      setDownloadErrors((prev) => ({ ...prev, [docId]: message }))
    } finally {
      if (objectUrl) {
        URL.revokeObjectURL(objectUrl)
      }
      setDownloadingMap((prev) => {
        const next = { ...prev }
        delete next[docId]
        return next
      })
    }
  }

  return (
    <section className="farm-card farm-stack" aria-labelledby="verif-history-heading">
      <h2 id="verif-history-heading" className="farm-card__heading">
        Lịch sử gửi hồ sơ xác minh
      </h2>

      {items.length === 0 ? (
        <p className="farm-copy">Bạn chưa gửi hồ sơ xác minh nào.</p>
      ) : (
        <>
          <ol className="verif-history-list">
            {items.map((requestItem) => {
              const statusMeta =
                VERIFICATION_REQUEST_STATUS_META[requestItem.status] ||
                VERIFICATION_REQUEST_STATUS_META.pending
              const submittedText = formatVietnameseDateTime(requestItem.submitted_at)
              const reviewedText = formatVietnameseDateTime(requestItem.reviewed_at)
              const documents = Array.isArray(requestItem.documents) ? requestItem.documents : []

              return (
                <li key={requestItem.id} className="verif-history-item">
                  <div className="verif-history-item__head">
                    <div>
                      <p className="verif-history-item__date">
                        {submittedText ? `Gửi lúc ${submittedText}` : 'Đã gửi hồ sơ xác minh'}
                      </p>
                      {reviewedText ? (
                        <p className="verif-history-item__sub">Xử lý lúc {reviewedText}</p>
                      ) : null}
                    </div>
                    <StatusBadge
                      label={statusMeta.label}
                      tone={statusMeta.tone}
                      icon={statusMeta.icon}
                    />
                  </div>

                  {typeof requestItem.review_note === 'string' &&
                  requestItem.review_note.trim() !== '' ? (
                    <p className="verif-history-item__note">
                      <strong>Ghi chú xét duyệt:</strong> {requestItem.review_note}
                    </p>
                  ) : null}

                  {documents.length > 0 ? (
                    <ul className="verif-doc-list" aria-label="Tài liệu đính kèm">
                      {documents.map((doc) => {
                        const docId = Number(doc.id)
                        const isPdf = doc.mime_type === 'application/pdf'
                        const isDownloading = Boolean(downloadingMap[docId])
                        const errorMessage = downloadErrors[docId]
                        const docLabel = DOC_TYPE_LABELS[doc.doc_type] || 'Tài liệu khác'

                        return (
                          <li key={docId} className="verif-doc-item">
                            <div className="verif-doc-row">
                              <div className="verif-file-meta">
                                {isPdf ? (
                                  <FileText
                                    className="verif-file-meta__icon"
                                    size={18}
                                    aria-hidden="true"
                                    focusable="false"
                                  />
                                ) : (
                                  <FileImage
                                    className="verif-file-meta__icon"
                                    size={18}
                                    aria-hidden="true"
                                    focusable="false"
                                  />
                                )}
                                <div className="verif-file-meta__text">
                                  <p className="verif-file-meta__name" title={doc.original_name}>
                                    {doc.original_name}
                                  </p>
                                  <p className="verif-file-meta__size">
                                    {docLabel} · {formatFileSize(doc.size_bytes)}
                                  </p>
                                </div>
                              </div>

                              <button
                                type="button"
                                className="farm-btn farm-btn--secondary farm-btn--compact shrink-0"
                                disabled={isDownloading}
                                aria-label={`Tải xuống ${doc.original_name}`}
                                onClick={() => handleDownload(doc)}
                              >
                                <Download size={16} aria-hidden="true" focusable="false" />
                                <span>{isDownloading ? 'Đang tải...' : 'Tải xuống'}</span>
                              </button>
                            </div>

                            {errorMessage ? (
                              <p className="farm-field__error" role="alert">
                                {errorMessage}
                              </p>
                            ) : null}
                          </li>
                        )
                      })}
                    </ul>
                  ) : null}
                </li>
              )
            })}
          </ol>

          {meta.last_page > 1 ? (
            <div className="farm-pagination" role="navigation" aria-label="Phân trang lịch sử xác minh">
              <p className="farm-pagination__info">
                Trang {meta.current_page} / {meta.last_page} · Tổng {meta.total} lần gửi
              </p>
              <div className="farm-pagination__controls">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={meta.current_page <= 1}
                  onClick={() => onPageChange(Math.max(1, meta.current_page - 1))}
                >
                  Trước
                </button>
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={meta.current_page >= meta.last_page}
                  onClick={() => onPageChange(Math.min(meta.last_page, meta.current_page + 1))}
                >
                  Sau
                </button>
              </div>
            </div>
          ) : null}
        </>
      )}
    </section>
  )
}
