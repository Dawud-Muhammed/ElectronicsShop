<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StockSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'demo'])) {
            return;
        }
        DB::transaction(function () {
            $branches = DB::table('branches')->orderBy('id')->pluck('id');
            DB::table('product_terms')->insertOrIgnore(['kind' => 'collection', 'name' => 'Deals']);
            foreach ($this->catalogue() as [$name, $category, $asset, $model, $brand, $color, $months, $description, $included, $specifications, $offers]) {
                $slug = Str::slug($name);
                $image = in_array($asset, ['phone', 'orange-phone', 'laptop', 'watch', 'buds', 'headphones', 'tv', 'hub'], true)
                    ? "/tech/studio.svg#$asset"
                    : "/tech/$asset.svg";
                // Reseeding a demo must never overwrite a price, relist an archived SKU or replenish sold stock.
                if (DB::table('products')->where('slug', $slug)->orWhere('attributes->Model', $model)->exists()) {
                    continue;
                }
                $product = DB::table('products')->insertGetId(compact('slug', 'name', 'category', 'brand', 'color', 'description', 'included', 'image') + [
                    'price' => min(array_column($offers, 2)) * 100,
                    'warranty_months' => $months,
                    'serialized' => $months > 0,
                    'collection' => in_array($model, ['HUB-6', 'PW40', 'BEAT', 'NX'], true) ? 'Deals' : null,
                    'attributes' => json_encode(['Model' => $model] + $specifications, JSON_THROW_ON_ERROR),
                    'status' => 'published',
                ]);
                DB::table('product_media')->insert(['product_id' => $product, 'url' => $image, 'alt' => "$name in $color"]);
                foreach (compact('category', 'brand', 'color') as $key => $value) {
                    DB::table('product_terms')->insertOrIgnore(['kind' => $key, 'name' => $value]);
                }
                foreach ($offers as [$sku, $size, $price]) {
                    $variant = DB::table('variants')->insertGetId([
                        'product_id' => $product, 'sku' => $sku, 'size' => $size, 'price' => $price * 100,
                        'cost' => $price * 72,
                    ]);
                    foreach ($branches as $branch) {
                        $quantity = in_array($sku, ['PW46-LTE', 'VX65', 'AB14-1T'], true) ? 2 : 8;
                        $opening = ['branch_id' => $branch, 'variant_id' => $variant, 'physical' => $quantity];
                        DB::table('inventory')->insert($opening);
                        DB::table('stock_movements')->insert($opening + [
                            'quantity' => $quantity, 'reserved' => 0, 'unavailable' => 0, 'type' => 'opening',
                            'reason' => 'Demo opening balance', 'reference' => 'OPEN-'.$sku,
                        ]);
                    }
                }
            }
        });
    }

    // Prices in the sample catalogue are in whole currency units. Model codes are exact compatibility keys.
    private function catalogue(): array
    {
        return [
            [
                'Nova X Pro', 'phones', 'phone', 'NX-PRO', 'Nova', 'Graphite', 12,
                'A bright 120 Hz OLED display and stabilized camera for crisp photos on the move. Choose your storage before checkout.',
                'Phone, USB-C cable and SIM tool',
                ['Display' => '6.7 in OLED', 'Refresh rate' => '120 Hz', 'Memory' => '12 GB', 'Camera' => '50 MP', 'Battery' => '5,000 mAh', 'Charging' => '45 W USB-C PD', 'Network' => '5G'],
                [['NX-PRO-256', '256 GB · Graphite', 74900], ['NX-PRO-512', '512 GB · Graphite', 82900]],
            ],
            [
                'Airbook 14', 'laptops', 'laptop', 'AB14', 'Airbook', 'Graphite', 24,
                'A lightweight 14-inch notebook for study and travel. Two USB-C ports support charging and an external display.',
                'Laptop, 65 W charger and cable',
                ['Display' => '14 in IPS', 'Resolution' => '2240 × 1400', 'Processor' => 'A8 · 8 cores', 'Ports' => '2 × USB-C, HDMI', 'Battery' => '62 Wh', 'Weight' => '1.3 kg', 'Charging' => '65 W USB-C PD'],
                [['AB14-512', '16 GB · 512 GB', 89900], ['AB14-1T', '32 GB · 1 TB', 109900]],
            ],
            [
                'Pulse Watch', 'watches', 'watch', 'PW46', 'Pulse', 'Orange', 12,
                'A bright round face, tactile controls and built-in GPS for outdoor runs. The adjustable sport band is easy to change.',
                'Watch, orange band and magnetic charger',
                ['Display' => '1.5 in AMOLED', 'Case' => '46 mm', 'Battery' => 'Up to 7 days', 'GPS' => 'Built in', 'Water resistance' => '5 ATM', 'Compatible with' => 'NX-PRO, NX'],
                [['PW46', '46 mm · GPS', 16500], ['PW46-LTE', '46 mm · GPS + LTE', 19900]],
            ],
            [
                'Airbuds Pro', 'audio', 'buds', 'AB-PRO', 'Airbuds', 'Pearl white', 12,
                'Compact wireless earbuds with active noise cancellation and a pocket-sized charging case. Switch to transparency mode to hear your surroundings.',
                'Earbuds, charging case, three tip sizes and USB-C cable',
                ['Type' => 'In-ear', 'Battery' => '6 h · 30 h with case', 'Noise cancellation' => 'Active', 'Connection' => 'Bluetooth 5.3', 'Charging' => 'USB-C', 'Compatible with' => 'NX-PRO, NX, AB14, AB16, PAD11'],
                [['AB-PRO-W', 'Wireless · ANC', 8900]],
            ],
            [
                'Aero H1', 'audio', 'headphones', 'H1', 'Aero', 'Titanium', 12,
                'Adaptive noise cancellation softens background sound. Padded ear cups and a brushed metal dial keep long listening sessions comfortable.',
                'Headphones, zip case, USB-C cable and 3.5 mm cable',
                ['Type' => 'Over-ear', 'Battery' => '40 h', 'Noise cancellation' => 'Adaptive', 'Connection' => 'Bluetooth 5.3 · 3.5 mm', 'Charging' => 'USB-C', 'Drivers' => '40 mm', 'Compatible with' => 'NX-PRO, NX, AB14, AB16, PAD11, VX55, VX65'],
                [['H1-TI', 'Titanium', 12900], ['H1-GR', 'Graphite', 12900], ['H1-OR', 'Orange', 12900]],
            ],
            [
                'Vision X55', 'tvs', 'tv', 'VX55', 'Vision', 'Graphite', 24,
                'A slim 55-inch 4K smart TV with three HDMI inputs for a console, media player and sound system.',
                'TV, tabletop stand, remote and power lead',
                ['Display' => '55 in LED', 'Resolution' => '3840 × 2160', 'Refresh rate' => '60 Hz', 'Ports' => '3 × HDMI, 2 × USB', 'Audio' => '20 W'],
                [['VX55', '55 in · 4K', 58500]],
            ],
            [
                'Link Hub 6', 'accessories', 'hub', 'HUB-6', 'Link', 'Titanium', 0,
                'Connect a display, memory cards and wired accessories through one USB-C port. Video output requires DisplayPort Alt Mode.',
                'Six-port hub with integrated USB-C lead',
                ['Connection' => 'USB-C', 'Ports' => '2 × USB-A, HDMI, SD, microSD, USB-C PD', 'Power delivery' => 'Up to 100 W pass-through', 'Compatible with' => 'AB14, AB16, PAD11'],
                [['HUB-6', '6-in-1 · USB-C', 2900]],
            ],
            [
                'Focus M2', 'accessories', 'camera', 'FM2', 'Focus', 'Graphite', 12,
                'A compact mirrorless camera with a flexible zoom lens for everyday photography, travel and 4K video.',
                'Camera body, 16–50 mm lens, battery and strap',
                ['Sensor' => '24 MP APS-C', 'Video' => '4K · 30 fps', 'Storage' => 'SD card', 'Connection' => 'USB-C'],
                [['FM2-KIT', '16–50 mm lens kit', 63900]],
            ],
            [
                'Type K75', 'accessories', 'keyboard', 'K75', 'Type', 'Graphite', 0,
                'A compact mechanical keyboard with tactile switches and a removable cable. Pair up to three devices.',
                'Keyboard, USB-C cable and keycap puller',
                ['Layout' => '75% · English', 'Connection' => 'Bluetooth · USB-C', 'Switches' => 'Tactile', 'Compatible with' => 'AB14, AB16, PAD11'],
                [['K75', '75% · Tactile', 4900]],
            ],
            [
                'Aero Beat', 'audio', 'speaker', 'BEAT', 'Aero', 'Graphite', 12,
                'Portable stereo sound in a compact enclosure. Use the physical controls to adjust playback away from your phone.',
                'Speaker and USB-C cable',
                ['Type' => 'Portable speaker', 'Battery' => '16 h', 'Connection' => 'Bluetooth 5.3', 'Charging' => 'USB-C', 'Audio' => '30 W', 'Compatible with' => 'NX-PRO, NX, AB14, AB16, PAD11'],
                [['BEAT-30', '30 W · Stereo', 6900]],
            ],
            [
                'Volt 65', 'accessories', 'charger', 'V65', 'Volt', 'Pearl white', 0,
                'A compact 65 W power adapter for USB-C laptops and phones. Delivered power depends on the device and cable.',
                'Power adapter and 100 W rated USB-C cable',
                ['Connection' => 'USB-C', 'Power delivery' => '65 W PD', 'Input' => '100–240 V', 'Compatible with' => 'NX-PRO, NX, AB14, PAD11'],
                [['V65', '65 W · USB-C PD', 3500]],
            ],
            [
                'Glide M1', 'accessories', 'mouse', 'M1', 'Glide', 'Graphite', 0,
                'A quiet wireless mouse with adjustable pointer speed for work or travel.',
                'Mouse, compact USB receiver and cable',
                ['Connection' => 'Bluetooth · USB-A receiver', 'Sensor' => '4,000 DPI', 'Charging' => 'USB-C', 'Compatible with' => 'AB14, AB16, PAD11'],
                [['M1', 'Wireless · 4,000 DPI', 2300]],
            ],
            [
                'Nova Pad 11', 'accessories', 'tablet', 'PAD11', 'Nova', 'Graphite', 12,
                'An 11-inch tablet with USB-C video output, a sharp reading display and room for offline downloads.',
                'Tablet and USB-C cable',
                ['Display' => '11 in IPS', 'Refresh rate' => '90 Hz', 'Memory' => '8 GB', 'Battery' => '8,500 mAh', 'Charging' => '30 W USB-C PD'],
                [['PAD-128', '128 GB · Wi-Fi', 32900], ['PAD-256', '256 GB · Wi-Fi', 37900]],
            ],
            [
                'Arc One', 'accessories', 'console', 'ARC1', 'Arc', 'Graphite', 12,
                'A home console with fast solid-state storage and support for high-refresh displays. Includes a wireless controller.',
                'Console, controller, HDMI cable and power lead',
                ['Video' => '4K · up to 120 Hz', 'Storage' => '1 TB SSD', 'Connection' => 'HDMI 2.1', 'Compatible with' => 'VX55, VX65'],
                [['ARC1', '1 TB · Digital', 54900]],
            ],
            [
                'Nova X', 'phones', 'orange-phone', 'NX', 'Nova', 'Orange', 12,
                'A smaller everyday handset with a smooth OLED screen and dual-camera system.',
                'Phone, USB-C cable and SIM tool',
                ['Display' => '6.3 in OLED', 'Refresh rate' => '90 Hz', 'Memory' => '8 GB', 'Camera' => '48 MP', 'Battery' => '4,500 mAh', 'Charging' => '30 W USB-C PD', 'Network' => '5G'],
                [['NX-128', '128 GB · Orange', 47900], ['NX-256', '256 GB · Orange', 52900]],
            ],
            [
                'Airbook 16', 'laptops', 'laptop', 'AB16', 'Airbook', 'Graphite', 24,
                'A larger canvas for editing and design, with a ten-core processor and a full-size HDMI output.',
                'Laptop, 100 W charger and cable',
                ['Display' => '16 in OLED', 'Resolution' => '3200 × 2000', 'Processor' => 'A10 · 10 cores', 'Ports' => '3 × USB-C, HDMI', 'Battery' => '84 Wh', 'Weight' => '1.8 kg', 'Charging' => '100 W USB-C PD'],
                [['AB16', '32 GB · 1 TB', 129900]],
            ],
            [
                'Pulse Mini', 'watches', 'watch', 'PW40', 'Pulse', 'Orange', 12,
                'A lightweight watch with a smaller case for everyday wear. Connect your phone to record route information.',
                'Watch, orange band and magnetic charger',
                ['Display' => '1.2 in AMOLED', 'Case' => '40 mm', 'Battery' => 'Up to 5 days', 'GPS' => 'Via phone', 'Water resistance' => '3 ATM', 'Compatible with' => 'NX-PRO, NX'],
                [['PW40', '40 mm · Bluetooth', 9900]],
            ],
            [
                'Vision X65', 'tvs', 'tv', 'VX65', 'Vision', 'Graphite', 24,
                'A 65-inch panel with a faster refresh rate and dedicated HDMI 2.1 inputs for smooth console gaming.',
                'TV, tabletop stand, remote and power lead',
                ['Display' => '65 in QLED', 'Resolution' => '3840 × 2160', 'Refresh rate' => '120 Hz', 'Ports' => '4 × HDMI, 2 × USB', 'Audio' => '40 W'],
                [['VX65', '65 in · 4K', 88900]],
            ],
        ];
    }
}
