<?php

declare(strict_types=1);

return [
    'accepted' => ':attribute phải được chấp nhận.',
    'confirmed' => ':attribute xác nhận không khớp.',
    'email' => ':attribute phải là địa chỉ email hợp lệ.',
    'exists' => ':attribute không tồn tại hoặc không còn hoạt động.',
    'in' => ':attribute không hợp lệ.',
    'integer' => ':attribute phải là số nguyên.',
    'invalid' => 'Dữ liệu gửi lên không hợp lệ.',
    'profile_update_empty' => 'Vui lòng cung cấp ít nhất một thông tin hợp lệ để cập nhật.',
    'max' => [
        'numeric' => ':attribute không được lớn hơn :max.',
        'string' => ':attribute không được dài hơn :max ký tự.',
    ],
    'min' => [
        'numeric' => ':attribute phải lớn hơn hoặc bằng :min.',
        'string' => ':attribute phải có ít nhất :min ký tự.',
    ],
    'password' => [
        'letters' => 'Mật khẩu phải có ít nhất một chữ cái.',
        'numbers' => 'Mật khẩu phải có ít nhất một chữ số.',
        'mixed' => 'Mật khẩu phải có cả chữ hoa và chữ thường.',
        'symbols' => 'Mật khẩu phải có ít nhất một ký hiệu.',
        'uncompromised' => 'Mật khẩu đã xuất hiện trong một vụ rò rỉ dữ liệu.',
    ],
    'regex' => ':attribute không đúng định dạng.',
    'required' => 'Vui lòng nhập :attribute.',
    'string' => ':attribute phải là chuỗi ký tự.',
    'unique' => ':attribute đã được sử dụng.',
    'attributes' => [
        'full_name' => 'họ và tên',
        'email' => 'email',
        'phone' => 'số điện thoại',
        'password' => 'mật khẩu',
        'role' => 'vai trò',
        'business_name' => 'tên doanh nghiệp',
        'address' => 'địa chỉ',
        'note' => 'ghi chú',
        'profile' => 'hồ sơ',
        'level' => 'cấp khu vực',
        'parent_id' => 'khu vực cha',
        'per_page' => 'số bản ghi mỗi trang',
        'page' => 'số trang',
        'name' => 'tên hộ nuôi',
        'representative_name' => 'tên người đại diện',
        'area_id' => 'khu vực',
        'description' => 'mô tả',
        'farm' => 'hồ sơ hộ nuôi',
    ],
];
