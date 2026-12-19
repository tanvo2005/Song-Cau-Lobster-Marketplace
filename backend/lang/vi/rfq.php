<?php

declare(strict_types=1);

return [
    'created' => 'Gửi yêu cầu báo giá thành công.',
    'quotation_created' => 'Gửi báo giá thành công.',
    'quotation_countered' => 'Gửi đề xuất điều chỉnh thành công.',
    'listing_not_open' => 'Nguồn cung hiện không ở trạng thái đang mở giao dịch.',
    'listing_unavailable_for_negotiation' => 'Nguồn cung đã bị ẩn, đóng hoặc không còn tồn tại, không thể tiếp tục đề xuất lại.',
    'duplicate_active' => 'Bạn đã có yêu cầu báo giá đang hoạt động cho nguồn cung này.',
    'not_awaiting_initial_quotation' => 'Yêu cầu báo giá không còn ở trạng thái chờ gửi báo giá đầu tiên.',
    'not_in_negotiation' => 'Yêu cầu báo giá không còn trong trạng thái thương lượng.',
    'quotation_outdated' => 'Đề xuất đã được cập nhật hoặc không còn là phiên bản mới nhất.',
    'not_your_turn' => 'Chưa đến lượt bạn phản hồi đề xuất này.',
    'expired' => 'Yêu cầu báo giá đã hết hạn, không thể gửi báo giá.',
    'quotation_expired' => 'Đề xuất báo giá đã hết hạn, không thể đề xuất lại.',
    'max_quotation_versions_reached' => 'Yêu cầu báo giá đã đạt giới hạn tối đa :max phiên bản thương lượng. Bạn chỉ có thể chấp nhận hoặc từ chối đề xuất hiện tại.',
    'identical_counter_proposal' => 'Đề xuất mới không thay đổi điều kiện thương mại nào so với phiên bản hiện tại. Nếu đồng ý, vui lòng chọn Chấp nhận.',
    'quantity_must_be_positive' => 'Số lượng cần mua phải lớn hơn 0.',
    'quotation_quantity_must_be_positive' => 'Số lượng báo giá phải lớn hơn 0.',
    'quotation_quantity_exceeds_stock' => 'Số lượng báo giá không được vượt quá khối lượng còn lại của nguồn cung (:available kg).',
    'size_grade_mismatch' => 'Phân hạng kích cỡ phải khớp với phân hạng của tin đăng nguồn cung.',
    'invalid_status_filter' => 'Giá trị lọc trạng thái yêu cầu báo giá không hợp lệ.',
    'rate_limited' => 'Bạn đã gửi yêu cầu báo giá quá nhiều lần. Vui lòng thử lại sau ít phút.',
    'read_rate_limited' => 'Bạn đang tải danh sách yêu cầu báo giá quá nhanh. Vui lòng thử lại sau ít phút.',
    'negotiate_rate_limited' => 'Bạn đã thực hiện thao tác thương lượng quá nhiều lần. Vui lòng thử lại sau ít phút.',
];
