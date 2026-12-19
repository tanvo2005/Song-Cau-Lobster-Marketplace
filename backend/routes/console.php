<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// S4-05b: quét hết hạn RFQ/báo giá mỗi 5 phút.
// withoutOverlapping(10) dùng cache lock ngắn (10 phút, driver 'database' ở dev) chỉ để tránh chạy thừa;
// tính đúng đắn vẫn do khóa hàng PK trong DB bảo đảm kể cả khi 2 tiến trình chạy chồng nhau.
Schedule::command('rfq:expire-stale --trigger=schedule')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);
