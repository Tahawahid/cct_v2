<?php

namespace Database\Seeders;

use App\Models\CpeMultiplierCategory;
use App\Models\CpeSetting;
use App\Models\CpeStage;
use Illuminate\Database\Seeder;

class CpeSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedSettings();
        $this->seedStages();
        $this->seedMultipliers();
    }

    private function seedSettings(): void
    {
        foreach ([
            [
                'key'       => 'total_project_days',
                'label'     => 'Baseline Total Project Days',
                'value'     => 196,
                'help_text' => 'Average full residential build duration (days) at 1.0x multiplier from Excavation to Flooring.',
            ],
            [
                'key'       => 'flooring_start_percent',
                'label'     => 'Flooring Start Percent',
                'value'     => 0.85,
                'help_text' => 'Overall project progress threshold (0.85 = 85%) when flooring installation begins.',
            ],
            [
                'key'       => 'unit_multiplier_rate',
                'label'     => 'Extra Unit Multiplier Rate',
                'value'     => 0.25,
                'help_text' => 'Additional duration multiplier added for each unit beyond the first (e.g. 0.25 per extra unit).',
            ],
            [
                'key'       => 'max_total_multiplier',
                'label'     => 'Maximum Combined Multiplier',
                'value'     => 5.0,
                'help_text' => 'Safety cap preventing extreme compounding when many slow factors are selected together.',
            ],
            [
                'key'       => 'calling_cooldown_hours',
                'label'     => 'Calling Cooldown Hours',
                'value'     => 48,
                'help_text' => 'Hours before a called lead returns to the active calling queue.',
            ],
        ] as $setting) {
            CpeSetting::query()->updateOrCreate(
                ['key' => $setting['key']],
                $setting
            );
        }
    }

    private function seedStages(): void
    {
        foreach ([
            ['excavation',    'Excavation',    1,  0.00, 0.05],
            ['foundation',    'Foundation',    2,  0.05, 0.15],
            ['framing',       'Framing',       3,  0.15, 0.35],
            ['roofing',       'Roofing',       4,  0.35, 0.38],
            ['windows',       'Windows',       5,  0.38, 0.42],
            ['mep_rough_in',  'MEP Rough-in',  6,  0.42, 0.50],
            ['building_wrap', 'Building Wrap', 7,  0.50, 0.52],
            ['insulation',    'Insulation',    8,  0.52, 0.55],
            ['cladding',      'Cladding',      9,  0.55, 0.60],
            ['drywall',       'Drywall',       10, 0.60, 0.63],
            ['stone_brick',   'Stone/Brick',   11, 0.63, 0.65],
            ['finishes',      'Finishes',      12, 0.65, 0.85],
            ['final_mep',     'Final MEP',     13, 0.80, 0.90],
            ['flooring',      'Flooring',      14, 0.85, 1.00],
        ] as [$key, $label, $sequence, $start, $end]) {
            CpeStage::query()->updateOrCreate(
                ['stage_key' => $key],
                [
                    'label'         => $label,
                    'sequence'      => $sequence,
                    'start_percent' => $start,
                    'end_percent'   => $end,
                    'active'        => true,
                ]
            );
        }
    }

    private function seedMultipliers(): void
    {
        $categories = [
            'work_activity'            => ['Work Activity', 'work_activity_level'],
            'materials'                => ['Materials on Site', 'materials_status'],
            'builder_type'             => ['Builder Type', 'builder_type'],
            'bottlenecks'              => ['Progress Bottlenecks', 'visible_bottlenecks'],
            'stories'                  => ['Stories', 'stories'],
            'square_footage'           => ['Square Footage', 'square_footage'],
            'lot_type'                 => ['Lot Type', 'lot_type'],
            'neighborhood_type'        => ['Neighborhood Type', 'neighborhood_type'],
            'architectural_complexity' => ['Architectural Complexity', 'architectural_complexity'],
        ];

        $options = [
            'work_activity' => [
                ['very_low',  'Very Low (No workers / idle)', 1.40],
                ['low',       'Low (1-2 workers)',            1.20],
                ['medium',    'Medium (3-5 workers)',         1.00],
                ['high',      'High (5-8 workers)',           0.90],
                ['very_high', 'Very High (8+ workers / rush)', 0.80],
            ],
            'materials' => [
                ['not_for_current_stage',    'Not for current stage',    1.30],
                ['for_current_stage',        'For current stage',        1.00],
                ['strong_for_current_stage', 'Strong for current stage', 0.90],
                ['for_future_stage',         'For future stage',         0.80],
                ['strong_for_future_stage',  'Strong for future stage',  0.70],
            ],
            'builder_type' => [
                ['owner_builder',           'Owner-Builder (Self-Contractor)', 1.40],
                ['small_builder',           'Small Builder (1-5/yr)',          1.20],
                ['established_builder',     'Established Builder (5-20/yr)',   1.00],
                ['volume_builder',          'Volume Builder (20+/yr)',         0.85],
                ['luxury_custom_builder',   'Luxury / Custom Builder',         1.30],
                ['flipper_renovator',       'Flipper / Renovator',             0.70],
                ['retiring_legacy_builder', 'Retiring / Legacy Builder',       1.25],
            ],
            'bottlenecks' => [
                ['material_money_shortage', 'Material / Money Shortage', 1.50],
                ['access_problems',         'Access Problems',           1.30],
                ['sequencing_issues',       'Sequencing Issues',         1.40],
                ['multiple_bottlenecks',    'Multiple Bottlenecks',      1.70],
            ],
            'stories' => [
                ['bungalow',          'Bungalow (1 story)',  0.85],
                ['standard_2_story',  'Standard 2-story',    1.00],
                ['three_story',       '3-story',             1.25],
                ['four_plus_stories', '4+ stories',          1.50],
            ],
            'square_footage' => [
                ['under_1500', 'Cottage (<1,500 sq ft)',    0.80],
                ['1500_2000',  'Small (1,500-2,000 sq ft)', 0.90],
                ['2000_2500',  'Medium (2,000-2,500 sq ft)', 1.00],
                ['2500_3500',  'Large (2,500-3,500 sq ft)', 1.30],
                ['3500_5000',  'XL (3,500-5,000 sq ft)',    1.60],
                ['5000_7000',  'Mansion (5,000-7,000 sq ft)', 2.00],
                ['7000_9000',  'Estate (7,000-9,000 sq ft)', 2.30],
                ['9000_12000', 'Mega (9,000-12,000 sq ft)', 2.60],
                ['12000_plus', '12,000+ sq ft',             3.00],
            ],
            'lot_type' => [
                ['flat_urban_lot',         'Flat urban lot',                   0.90],
                ['gentle_slope',           'Gentle slope',                     1.00],
                ['moderate_slope',         'Moderate slope',                   1.30],
                ['steep_slope',            'Steep slope',                      1.70],
                ['ravine_waterfront',      'Ravine / waterfront',              1.50],
                ['narrow_lot',             'Narrow lot (<50 ft)',              1.20],
                ['irregular_shape',        'Irregular shape',                  1.30],
                ['limited_access',         'Limited access (alley/laneway)',   1.40],
                ['mature_trees_protected', 'Mature trees protected',           1.30],
            ],
            'neighborhood_type' => [
                ['tract_development',        'Tract development',          0.85],
                ['suburban_subdivision',     'Suburban subdivision',       0.90],
                ['established_neighborhood', 'Established neighborhood',   1.00],
                ['transitional',             'Transitional / gentrifying', 1.10],
                ['luxury_custom',            'Luxury / custom area',       1.40],
                ['heritage_district',        'Heritage district',          1.80],
                ['waterfront_estate',        'Waterfront / estate',        1.50],
                ['rural',                    'Rural / acreage',            1.30],
                ['urban_infill',             'Urban infill',               1.20],
            ],
            'architectural_complexity' => [
                ['simple_box',         'Simple box',                    0.80],
                ['basic_l_shape',      'Basic L-shape',                 0.90],
                ['moderate',           'Moderate (multiple wings)',     1.00],
                ['complex',            'Complex (custom design)',       1.50],
                ['modern',             'Modern (flat roof/cantilevers)', 1.40],
                ['heritage_style',     'Heritage style (detailed)',     1.80],
                ['multi_level_split',  'Multi-level split',             1.30],
                ['curved_walls_roofs', 'Curved walls / roofs',          1.70],
                ['integrated_garage',  'Integrated garage / basement',  1.20],
                ['elevator_complex',   'Elevator / mechanical complex', 1.60],
            ],
        ];

        $categoryOrder = 1;
        foreach ($categories as $categoryKey => [$label, $inputField]) {
            $category = CpeMultiplierCategory::query()->updateOrCreate(
                ['category_key' => $categoryKey],
                [
                    'label'       => $label,
                    'input_field' => $inputField,
                    'sort_order'  => $categoryOrder++,
                    'active'      => true,
                ]
            );

            $optionOrder = 1;
            foreach ($options[$categoryKey] as [$optionKey, $optionLabel, $multiplier]) {
                $category->options()->updateOrCreate(
                    ['option_key' => $optionKey],
                    [
                        'label'      => $optionLabel,
                        'multiplier' => $multiplier,
                        'sort_order' => $optionOrder++,
                        'active'     => true,
                    ]
                );
            }
        }
    }
}
