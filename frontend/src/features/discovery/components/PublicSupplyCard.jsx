import { Image as ImageIcon, MapPin } from 'lucide-react'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { formatQuantityKg } from '../../supply/constants/supplyConstants'
import {
  PUBLIC_PRICE_DISCLAIMER,
  formatHarvestDate,
  formatPublicReferencePrice,
} from '../constants/discoveryConstants'

/**
 * Thẻ nguồn cung công khai dùng chung cho /nguon-cung và Section 4 trang chủ (S3-04).
 * Chỉ hiển thị cấp khu vực (5 phường/xã Sông Cầu), không lộ tọa độ bè nuôi.
 * Liên kết chi tiết /nguon-cung/:id chỉ kích hoạt ở S3-05 để tránh dẫn vào trang lỗi.
 * @param {{ listing: Record<string, any> }} props
 */
export function PublicSupplyCard({ listing }) {
  const isVerifiedFarm = listing?.farm?.verification_status === 'verified'
  const areaName = listing?.area?.name || 'Khu vực Sông Cầu'
  const speciesName = listing?.species?.name || 'Đang cập nhật'
  const sizeGradeName = listing?.size_grade?.name || 'Đang cập nhật'
  const farmName = listing?.farm?.name || 'Hộ nuôi tại Sông Cầu'
  const coverUrl = listing?.cover_image?.url || null
  const titleId = `public-supply-title-${listing.id}`

  return (
    <article className="discovery-card" aria-labelledby={titleId}>
      <div className="discovery-card__media">
        {coverUrl ? (
          <img
            className="discovery-card__image"
            src={coverUrl}
            alt={listing.title}
            width="400"
            height="300"
            loading="lazy"
            decoding="async"
          />
        ) : (
          <div className="discovery-card__placeholder" aria-hidden="true">
            <ImageIcon size={28} aria-hidden="true" focusable="false" />
            <span>Chưa có ảnh nguồn cung</span>
          </div>
        )}
        {isVerifiedFarm ? (
          <div className="discovery-card__badge-slot">
            <StatusBadge label="Hộ đã xác minh" tone="success" icon="shieldCheck" />
          </div>
        ) : null}
      </div>

      <div className="discovery-card__body">
        <h3 className="discovery-card__title" id={titleId}>
          {listing.title}
        </h3>

        <p className="discovery-card__location">
          <MapPin size={16} aria-hidden="true" focusable="false" />
          <span>{areaName}</span>
        </p>

        <p className="discovery-card__farm">{farmName}</p>

        <dl className="discovery-card__specs">
          <div>
            <dt>Loại tôm</dt>
            <dd>{speciesName}</dd>
          </div>
          <div>
            <dt>Kích cỡ</dt>
            <dd>{sizeGradeName}</dd>
          </div>
          <div>
            <dt>Còn lại</dt>
            <dd>{formatQuantityKg(listing.available_quantity_kg)}</dd>
          </div>
          <div>
            <dt>Thu hoạch dự kiến</dt>
            <dd>{formatHarvestDate(listing.expected_harvest_date)}</dd>
          </div>
        </dl>

        <div className="discovery-card__footer">
          <div className="discovery-card__price-block">
            <p className="discovery-card__price">
              {formatPublicReferencePrice(listing.reference_price)}
            </p>
            <p className="discovery-card__disclaimer">{PUBLIC_PRICE_DISCLAIMER}</p>
          </div>
          <span className="discovery-card__detail-note">Chi tiết sắp mở</span>
        </div>
      </div>
    </article>
  )
}
