import { useEffect, useRef, useState } from 'react'
import { ArrowLeft, Lock, MapPin } from 'lucide-react'
import { Link, useParams } from 'react-router-dom'
import { ErrorState } from '../../../components/feedback'
import { ApiError } from '../../../lib/httpClient'
import '../../farm/farm.css'
import '../styles/discovery.css'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { formatQuantityKg } from '../../supply/constants/supplyConstants'
import { fetchPublicSupplyDetail } from '../api/discoveryApi'
import { SupplyImageGallery } from '../components/SupplyImageGallery'
import { SupplyRoleActionBox } from '../components/SupplyRoleActionBox'
import {
  formatHarvestDate,
  formatPublicReferencePrice,
} from '../constants/discoveryConstants'

function formatWeightRange(sizeGrade) {
  if (!sizeGrade) {
    return null
  }
  const name = typeof sizeGrade.name === 'string' ? sizeGrade.name.toLowerCase() : ''
  if (name.includes('g/con') || name.includes('gram')) {
    return null
  }
  const min = sizeGrade.min_weight_g
  const max = sizeGrade.max_weight_g
  if (typeof min === 'number' && typeof max === 'number') {
    return `${min}–${max} g/con`
  }
  if (typeof min === 'number') {
    return `Từ ${min} g/con trở lên`
  }
  return null
}

function PublicSupplyDetailPage() {
  const { id } = useParams()
  const [listing, setListing] = useState(null)
  const [status, setStatus] = useState('loading')
  const [errorMessage, setErrorMessage] = useState('')
  const [reloadTick, setReloadTick] = useState(0)
  const requestSeqRef = useRef(0)

  useEffect(() => {
    const controller = new AbortController()
    const seq = requestSeqRef.current + 1
    requestSeqRef.current = seq

    setStatus('loading')
    setErrorMessage('')

    fetchPublicSupplyDetail(id || '', { signal: controller.signal })
      .then((data) => {
        if (requestSeqRef.current !== seq) {
          return
        }
        if (!data) {
          setListing(null)
          setStatus('not_found')
          return
        }
        setListing(data)
        setStatus('data')
      })
      .catch((error) => {
        if (error?.name === 'AbortError' || requestSeqRef.current !== seq) {
          return
        }
        if (error instanceof ApiError && error.status === 404) {
          setListing(null)
          setStatus('not_found')
          return
        }
        setErrorMessage(error?.message || 'Không thể tải chi tiết nguồn cung. Vui lòng thử lại.')
        setStatus('error')
      })

    return () => {
      controller.abort()
    }
  }, [id, reloadTick])

  if (status === 'loading') {
    return (
      <div className="discovery-page">
        <div className="page-container">
          <div
            className="detail-skeleton"
            role="status"
            aria-label="Đang tải chi tiết nguồn cung"
            aria-live="polite"
          >
            <div className="detail-skeleton__left" aria-hidden="true">
              <div className="discovery-skeleton__media" />
              <div className="discovery-skeleton__line" />
              <div className="discovery-skeleton__line discovery-skeleton__line--short" />
            </div>
            <div className="detail-skeleton__right" aria-hidden="true">
              <div className="discovery-skeleton__line" />
              <div className="discovery-skeleton__line discovery-skeleton__line--short" />
              <div className="discovery-skeleton__line" />
            </div>
          </div>
        </div>
      </div>
    )
  }

  if (status === 'not_found') {
    return (
      <div className="discovery-page">
        <div className="page-container">
          <section className="discovery-empty" aria-labelledby="detail-not-found-heading">
            <h1 className="discovery-empty__title" id="detail-not-found-heading">
              Tin đăng không tồn tại hoặc đã ngừng mở giao dịch
            </h1>
            <p className="discovery-empty__message">
              Nguồn cung bạn tìm có thể đã kết thúc, tạm ẩn hoặc đường dẫn không còn hợp lệ.
            </p>
            <Link
              className="button button--small button--outline discovery-empty__action"
              to="/nguon-cung"
            >
              <ArrowLeft size={16} aria-hidden="true" focusable="false" />
              <span>Quay về danh sách nguồn cung</span>
            </Link>
          </section>
        </div>
      </div>
    )
  }

  if (status === 'error') {
    return (
      <div className="discovery-page">
        <div className="page-container">
          <ErrorState
            title="Không thể tải chi tiết nguồn cung"
            message={errorMessage}
            onRetry={() => setReloadTick((tick) => tick + 1)}
            retryLabel="Thử lại"
          />
        </div>
      </div>
    )
  }

  const isVerifiedFarm = listing?.farm?.verification_status === 'verified'
  const weightRange = formatWeightRange(listing?.size_grade)
  const areaName = listing?.area?.name || 'Khu vực Sông Cầu'
  const farmAreaName = listing?.farm?.area?.name || areaName

  return (
    <div className="discovery-page">
      <div className="page-container">
        <nav className="discovery-breadcrumb" aria-label="Đường dẫn">
          <ol className="discovery-breadcrumb__list">
            <li>
              <Link className="discovery-breadcrumb__link" to="/">
                Trang chủ
              </Link>
            </li>
            <li aria-hidden="true">/</li>
            <li>
              <Link className="discovery-breadcrumb__link" to="/nguon-cung">
                Nguồn cung
              </Link>
            </li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">{listing.title}</li>
          </ol>
        </nav>

        <header className="detail-header">
          <div className="detail-header__top">
            <StatusBadge label="Đang mở" tone="success" icon="checkCircle" />
            <span className="detail-header__area">
              <MapPin size={16} aria-hidden="true" focusable="false" />
              <span>{areaName}</span>
            </span>
          </div>
          <h1 className="detail-header__title">{listing.title}</h1>
        </header>

        <div className="detail-layout">
          <div className="detail-layout__main">
            <SupplyImageGallery images={listing.images} title={listing.title} />

            <section className="detail-card" aria-labelledby="detail-specs-heading">
              <h2 className="detail-card__heading" id="detail-specs-heading">
                Thông số nguồn cung
              </h2>
              <dl className="detail-specs">
                <div>
                  <dt>Loại tôm</dt>
                  <dd>
                    {listing?.species?.name || 'Đang cập nhật'}
                    {listing?.species?.scientific_name ? (
                      <span className="detail-specs__sub">
                        {' '}({listing.species.scientific_name})
                      </span>
                    ) : null}
                  </dd>
                </div>
                <div>
                  <dt>Hạng kích cỡ</dt>
                  <dd>
                    {listing?.size_grade?.name || 'Đang cập nhật'}
                    {weightRange ? (
                      <span className="detail-specs__sub"> · {weightRange}</span>
                    ) : null}
                  </dd>
                </div>
                <div>
                  <dt>Số lượng còn lại</dt>
                  <dd>{formatQuantityKg(listing.available_quantity_kg)}</dd>
                </div>
                <div>
                  <dt>Sản lượng dự kiến</dt>
                  <dd>{formatQuantityKg(listing.expected_quantity_kg)}</dd>
                </div>
                <div>
                  <dt>Ngày dự kiến thu hoạch</dt>
                  <dd>{formatHarvestDate(listing.expected_harvest_date)}</dd>
                </div>
                <div>
                  <dt>Khu vực nuôi</dt>
                  <dd>{areaName}</dd>
                </div>
              </dl>
            </section>

            <section className="detail-card" aria-labelledby="detail-desc-heading">
              <h2 className="detail-card__heading" id="detail-desc-heading">
                Mô tả chi tiết
              </h2>
              <p className="detail-description">
                {listing.description || 'Hộ nuôi chưa bổ sung mô tả chi tiết cho nguồn cung này.'}
              </p>
            </section>

            <section className="detail-card" aria-labelledby="detail-area-heading">
              <h2 className="detail-card__heading" id="detail-area-heading">
                Khu vực nuôi trồng
              </h2>
              <p className="detail-area-name">
                <MapPin size={18} aria-hidden="true" focusable="false" />
                <span>{areaName} — Sông Cầu</span>
              </p>
              <p className="detail-privacy-box">
                <Lock size={16} aria-hidden="true" focusable="false" />
                <span>
                  Vị trí chỉ hiển thị ở cấp phường/xã nhằm bảo vệ quyền riêng tư tọa độ bè nuôi.
                </span>
              </p>
            </section>
          </div>

          <aside className="detail-layout__side" aria-label="Tóm tắt giá và thông tin hộ nuôi">
            <div className="detail-sticky">
              <section className="detail-price-card" aria-labelledby="detail-price-heading">
                <h2 className="detail-price-card__eyebrow" id="detail-price-heading">
                  Giá tham khảo
                </h2>
                <p className="detail-price-card__value">
                  {formatPublicReferencePrice(listing.reference_price)}
                </p>
                <p className="detail-price-card__note">
                  Giá tham khảo (VNĐ/kg) — giá cuối cùng do hai bên thương lượng trực tiếp.
                </p>

                <SupplyRoleActionBox listing={listing} />
              </section>

              <section className="detail-card" aria-labelledby="detail-farm-heading">
                <h2 className="detail-card__heading" id="detail-farm-heading">
                  Thông tin hộ nuôi
                </h2>
                <div className="detail-farm__header">
                  <p className="detail-farm__name">{listing?.farm?.name || 'Hộ nuôi tại Sông Cầu'}</p>
                  {isVerifiedFarm ? (
                    <StatusBadge label="Hộ đã xác minh" tone="success" icon="shieldCheck" />
                  ) : null}
                </div>
                <p className="detail-farm__area">
                  <MapPin size={15} aria-hidden="true" focusable="false" />
                  <span>{farmAreaName}</span>
                </p>
                {listing?.farm?.description ? (
                  <p className="detail-farm__desc">{listing.farm.description}</p>
                ) : null}
              </section>
            </div>
          </aside>
        </div>
      </div>
    </div>
  )
}

export default PublicSupplyDetailPage
