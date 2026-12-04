<?php

declare(strict_types=1);

return [
    'accepted' => ':attribute phải được chấp nhận.',
    'confirmed' => ':attribute xác nhận không khớp.',
    'email' => ':attribute phải là địa chỉ email hợp lệ.',
    'in' => ':attribute không hợp lệ.',
    'invalid' => 'Dữ liệu gửi lên không hợp lệ.',
    'max' => [
        'string' => ':attribute không được dài hơn :max ký tự.',
    ],
    'min' => [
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
    ],
];
