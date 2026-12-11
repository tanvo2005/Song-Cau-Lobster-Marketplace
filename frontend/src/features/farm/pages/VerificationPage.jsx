import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { AlertCircle, AlertTriangle, Anchor, CheckCircle2, Info } from 'lucide-react'
import { AUTH_MESSAGES } from '../../../constants/auth'
import { ApiError } from '../../../lib/httpClient'
import { fetchVerificationOverview, submitVerificationRequest } from '../api/verificationApi'
import { FarmerWorkspaceLayout } from '../components/FarmerWorkspaceLayout'
import { StatusBadge } from '../components/StatusBadge'
import { VerificationHistoryList } from '../components/VerificationHistoryList'
import { VerificationUploadForm } from '../components/VerificationUploadForm'
import {
  VERIFICATION_STATUS_META,
  formatVietnameseDate,
  formatVietnameseDateTime,
} from '../constants/farmConstants'

/**
 * Trang Gửi & Theo dõi Hồ sơ Xác minh Hộ nuôi (/ho-nuoi/xac-minh).
 */
export function VerificationPage() {
  const [overview, setOverview] = useState(null)
  const [page, setPage] = useState(1)
  const [reloadTick, setReloadTick] = useState(0)
  const [isLoading, setIsLoading] = useState(true)
  const [loadError, setLoadError] = useState('')
  const [requiresFarmProfile, setRequiresFarmProfile] = useState(false)
  const [successMessage, setSuccessMessage] = useState('')

  const loadOverview = useCallback(async (signal) => {
    setIsLoading(true)
    setLoadError('')

    try {
      const result = await fetchVerificationOverview({ page, signal })
      if (signal?.aborted) {
        return
      }
      setRequiresFarmProfile(false)
      setOverview(result)
    } catch (error) {
      if (error?.name === 'AbortError') {
        return
      }

      if (error instanceof ApiError && error.status === 409) {
        setRequiresFarmProfile(true)
        setOverview(null)
        return
      }

      setLoadError(error instanceof ApiError ? error.message : AUTH_MESSAGES.unknownError)
    } finally {
      if (!signal?.aborted) {
        setIsLoading(false)
      }
    }
  }, [page])

  useEffect(() => {
    const controller = new AbortController()
    loadOverview(controller.signal)
    return () => controller.abort()
  }, [loadOverview, reloadTick])

  const handleSubmitVerification = async (items) => {
    try {
      const result = await submitVerificationRequest(items)
      setSuccessMessage(result.message)
      setPage(1)
      setReloadTick((tick) => tick + 1)
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        setReloadTick((tick) => tick + 1)
      }
      throw error
    }
  }

  const verificationStatus = overview?.verification_status || 'unsubmitted'
  const statusMeta =
    VERIFICATION_STATUS_META[verificationStatus] || VERIFICATION_STATUS_META.unsubmitted
  const latestRequest = overview?.latest_request || null
  const historyData = overview?.history?.data || []
  const historyMeta = overview?.history?.meta || {
    current_page: 1,
    last_page: 1,
    per_page: 20,
    total: 0,
  }

  const canSubmit = verificationStatus === 'unsubmitted' || verificationStatus === 'rejected'
  const latestSubmittedAt = formatVietnameseDateTime(latestRequest?.submitted_at)
  const verifiedDateText = formatVietnameseDate(overview?.verified_at)

  let statusExplanation =
    'Hộ nuôi chưa gửi hồ sơ xác minh. Bạn vẫn có thể quản lý bè và đăng tin nguồn cung; xác minh giúp tăng uy tín với thương lái.'
  if (verificationStatus === 'pending') {
    statusExplanation = latestSubmittedAt
      ? `Hồ sơ của bạn đã được gửi lúc ${latestSubmittedAt} và đang chờ quản trị viên xét duyệt. Bạn chưa thể gửi hồ sơ mới trong thời gian chờ.`
      : 'Hồ sơ của bạn đang chờ quản trị viên xét duyệt. Bạn chưa thể gửi hồ sơ mới trong thời gian chờ.'
  } else if (verificationStatus === 'verified') {
    statusExplanation = verifiedDateText
      ? `Hộ nuôi đã được xác minh ngày ${verifiedDateText}. Trạng thái xác minh giúp thương lái an tâm khi kết nối giao dịch.`
      : 'Hộ nuôi đã được xác minh. Trạng thái xác minh giúp thương lái an tâm khi kết nối giao dịch.'
  } else if (verificationStatus === 'rejected') {
    statusExplanation =
      'Hồ sơ xác minh gần nhất chưa đạt yêu cầu. Vui lòng xem lý do bên dưới, chuẩn bị lại tài liệu và gửi lại.'
  }

  const latestReviewNote =
    verificationStatus === 'rejected' &&
    typeof latestRequest?.review_note === 'string' &&
    latestRequest.review_note.trim() !== ''
      ? latestRequest.review_note
      : ''

  return (
    <FarmerWorkspaceLayout
      activeNavId="verification"
      breadcrumbLabel="Xác minh hộ nuôi"
      pageTitle="Xác minh hộ nuôi"
      pageSubtitle="Gửi giấy tờ chứng minh để tăng độ tin cậy với thương lái khi giao dịch trên SC-Lobster."
    >
      {isLoading ? (
        <div
          className="farm-stack"
          role="status"
          aria-live="polite"
          aria-label="Đang tải thông tin xác minh hộ nuôi"
        >
          <span className="sr-only">Đang tải thông tin xác minh hộ nuôi...</span>
          <div className="farm-card farm-stack">
            <div className="farm-skeleton h-5 w-40" />
            <div className="farm-skeleton h-8 w-56" />
            <div className="farm-skeleton h-4 w-full" />
          </div>
          <div className="farm-card farm-stack">
            <div className="farm-skeleton h-6 w-52" />
            <div className="farm-skeleton h-28 w-full" />
          </div>
          <div className="farm-card farm-stack">
            <div className="farm-skeleton h-6 w-48" />
            <div className="farm-skeleton h-14 w-full" />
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
            <h2 className="farm-card__heading">Không thể tải thông tin xác minh</h2>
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
            Bạn cần hoàn tất hồ sơ hộ nuôi trước khi gửi tài liệu xác minh.
          </p>
          <Link to="/ho-nuoi/ho-so-ho-nuoi" className="farm-btn farm-btn--primary">
            Khai báo hồ sơ hộ nuôi ngay
          </Link>
        </div>
      ) : (
        <div className="verif-sections">
          {successMessage ? (
            <div className="farm-notice farm-notice--success" role="status" aria-live="polite">
              <CheckCircle2
                className="farm-notice__icon"
                size={18}
                aria-hidden="true"
                focusable="false"
              />
              <span>{successMessage}</span>
            </div>
          ) : null}

          <section className="farm-card farm-stack" aria-labelledby="verif-status-heading">
            <div className="verif-status-top">
              <p id="verif-status-heading" className="farm-banner__eyebrow">
                Trạng thái hiện tại
              </p>
              <StatusBadge
                label={statusMeta.label}
                tone={statusMeta.tone}
                icon={statusMeta.icon}
              />
            </div>

            <p className="farm-copy">{statusExplanation}</p>

            {latestReviewNote ? (
              <div className="farm-notice farm-notice--danger">
                <AlertCircle
                  className="farm-notice__icon"
                  size={18}
                  aria-hidden="true"
                  focusable="false"
                />
                <div className="verif-reject-body">
                  <p className="verif-reject-body__title">Lý do từ chối từ quản trị viên</p>
                  <p className="verif-reject-body__text">{latestReviewNote}</p>
                </div>
              </div>
            ) : null}
          </section>

          {canSubmit ? (
            <VerificationUploadForm
              isResubmission={verificationStatus === 'rejected'}
              onSubmit={handleSubmitVerification}
            />
          ) : (
            <div className="farm-notice farm-notice--mint">
              <Info className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
              <span>
                {verificationStatus === 'pending'
                  ? 'Hồ sơ xác minh của bạn đang chờ quản trị viên xét duyệt. Bạn chưa thể gửi thêm hồ sơ mới trong lúc này.'
                  : 'Hộ nuôi của bạn đã được xác minh nên không cần gửi thêm hồ sơ xác minh mới.'}
              </span>
            </div>
          )}

          <VerificationHistoryList
            items={historyData}
            meta={historyMeta}
            onPageChange={(nextPage) => setPage(nextPage)}
          />
        </div>
      )}
    </FarmerWorkspaceLayout>
  )
}
