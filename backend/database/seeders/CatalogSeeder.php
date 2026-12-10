<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AreaLevel;
use App\Models\Area;
use App\Models\LobsterSpecies;
use App\Models\SizeGrade;
use Illuminate\Database\Seeder;

final class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedAreas();
        $this->seedLobsterSpecies();
        $this->seedSizeGrades();
    }

    private function seedAreas(): void
    {
        $areas = [
            [
                'code' => 'PHUONG_XUAN_DAI',
                'name' => 'Phường Xuân Đài',
                'level' => AreaLevel::Ward->value,
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'code' => 'PHUONG_SONG_CAU',
                'name' => 'Phường Sông Cầu',
                'level' => AreaLevel::Ward->value,
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'code' => 'XA_XUAN_THO',
                'name' => 'Xã Xuân Thọ',
                'level' => AreaLevel::Ward->value,
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'code' => 'XA_XUAN_CANH',
                'name' => 'Xã Xuân Cảnh',
                'level' => AreaLevel::Ward->value,
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'code' => 'XA_XUAN_LOC',
                'name' => 'Xã Xuân Lộc',
                'level' => AreaLevel::Ward->value,
                'parent_id' => null,
                'latitude' => null,
                'longitude' => null,
                'sort_order' => 5,
                'is_active' => true,
            ],
        ];

        foreach ($areas as $area) {
            $code = $area['code'];
            unset($area['code']);

            Area::updateOrCreate(['code' => $code], $area);
        }
    }

    private function seedLobsterSpecies(): void
    {
        $speciesList = [
            [
                'code' => 'TOM_HUM_BONG',
                'name' => 'Tôm hùm bông',
                'scientific_name' => 'Panulirus ornatus',
                'description' => 'Tên thông dụng khác: tôm hùm sao. Thuộc danh mục sản phẩm MVP của SC-Lobster; nguồn cung thực tế biến động theo mùa vụ và thị trường, hộ nuôi chỉ đăng sản phẩm thực tế đang nuôi hoặc có thể cung cấp.',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'code' => 'TOM_HUM_XANH',
                'name' => 'Tôm hùm xanh',
                'scientific_name' => 'Panulirus homarus',
                'description' => 'Còn gọi là tôm hùm đá trong tài liệu kỹ thuật thủy sản. Đối tượng nuôi chủ lực tại địa bàn Sông Cầu; hộ nuôi chỉ đăng nguồn cung thực tế đang nuôi hoặc có thể cung cấp.',
                'sort_order' => 2,
                'is_active' => true,
            ],
        ];

        foreach ($speciesList as $species) {
            $code = $species['code'];
            unset($species['code']);

            LobsterSpecies::updateOrCreate(['code' => $code], $species);
        }
    }

    private function seedSizeGrades(): void
    {
        $sizeGrades = [
            [
                'code' => 'UNDER_200G',
                'name' => 'Dưới 200g/con (< 0,2 kg)',
                'min_weight_g' => 1,
                'max_weight_g' => 199,
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'code' => 'G200_299',
                'name' => '200g – 299g/con (0,2 – dưới 0,3 kg)',
                'min_weight_g' => 200,
                'max_weight_g' => 299,
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'code' => 'G300_399',
                'name' => '300g – 399g/con (0,3 – dưới 0,4 kg)',
                'min_weight_g' => 300,
                'max_weight_g' => 399,
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'code' => 'G400_499',
                'name' => '400g – 499g/con (0,4 – dưới 0,5 kg)',
                'min_weight_g' => 400,
                'max_weight_g' => 499,
                'sort_order' => 4,
                'is_active' => true,
            ],
            [
                'code' => 'G500_699',
                'name' => '500g – 699g/con (0,5 – dưới 0,7 kg)',
                'min_weight_g' => 500,
                'max_weight_g' => 699,
                'sort_order' => 5,
                'is_active' => true,
            ],
            [
                'code' => 'G700_999',
                'name' => '700g – 999g/con (0,7 – dưới 1,0 kg)',
                'min_weight_g' => 700,
                'max_weight_g' => 999,
                'sort_order' => 6,
                'is_active' => true,
            ],
            [
                'code' => 'G1000_1999',
                'name' => '1.000g – 1.999g/con (1,0 – dưới 2,0 kg)',
                'min_weight_g' => 1000,
                'max_weight_g' => 1999,
                'sort_order' => 7,
                'is_active' => true,
            ],
            [
                'code' => 'G2000_UP',
                'name' => 'Từ 2.000g/con trở lên (≥ 2,0 kg)',
                'min_weight_g' => 2000,
                'max_weight_g' => null,
                'sort_order' => 8,
                'is_active' => true,
            ],
        ];

        foreach ($sizeGrades as $sizeGrade) {
            $code = $sizeGrade['code'];
            unset($sizeGrade['code']);

            SizeGrade::updateOrCreate(['code' => $code], $sizeGrade);
        }
    }
}
