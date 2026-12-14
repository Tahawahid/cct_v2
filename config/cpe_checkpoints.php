<?php

/**
 * Per-stage visual checkpoint descriptions from Software Suite Description.pdf.
 *
 * @var array<string, array<int, string>>
 */
return [
    'excavation' => [
        0   => 'Not started',
        25  => 'Marked, equipment onsite',
        50  => 'Trenching underway',
        75  => 'Digging nearly complete',
        100 => 'Excavation done, ready for foundation',
    ],
    'foundation' => [
        0   => 'Forms not set',
        25  => 'Forms in place, rebar visible',
        50  => 'Concrete poured, curing',
        75  => 'Forms removed, waterproofing',
        100 => 'Foundation fully cured, backfilled',
    ],
    'framing' => [
        0   => 'No framing',
        25  => 'Floor joists, subfloor down',
        50  => 'Walls going up, sheathing started',
        75  => 'Roof trusses going up, interior walls framed',
        100 => 'Framing complete, sheathing done, ready for roof',
    ],
    'roofing' => [
        0   => 'No roofing',
        25  => 'Underlayment, flashing started',
        50  => 'Shingles/tiles halfway',
        75  => 'Roof nearly complete, ridge cap missing',
        100 => 'Roof fully shingled, vents installed',
    ],
    'windows' => [
        0   => 'No windows',
        25  => 'Openings flashed, first few windows in',
        50  => 'Half the windows installed',
        75  => 'All windows in, trim not finished',
        100 => 'Windows fully installed, sealed, trimmed',
    ],
    'mep_rough_in' => [
        0   => 'Rough-in not started',
        25  => 'Electrical, plumbing, HVAC rough-in begins',
        50  => 'Rough-in underway',
        75  => 'Rough-in nearly complete',
        100 => 'Rough-in complete, inspected',
    ],
    'building_wrap' => [
        0   => 'No wrap',
        25  => 'Partial wrap (back wall only)',
        50  => 'Most walls wrapped',
        75  => 'Fully wrapped, seams taped',
        100 => 'Wrap inspected, ready for cladding',
    ],
    'insulation' => [
        0   => 'No insulation',
        25  => 'Batts delivered, partial walls done',
        50  => 'Half the house insulated',
        75  => 'Nearly fully insulated, attic started',
        100 => 'All insulation installed, vapor barrier up',
    ],
    'cladding' => [
        0   => 'No siding/brick',
        25  => 'Starter strip, corner boards',
        50  => 'Siding halfway up walls',
        75  => 'Most siding up, trim missing',
        100 => 'Siding fully installed, caulked, trimmed',
    ],
    'drywall' => [
        0   => 'No drywall',
        25  => 'Sheets delivered, hanging started',
        50  => 'All sheets hung, taping/mudding begun',
        75  => 'Second coat applied, sanding in progress',
        100 => 'Drywall finished, primed, ready for paint',
    ],
    'stone_brick' => [
        0   => 'No stone/brick',
        25  => 'Material delivered, scratch coat applied',
        50  => 'Stone/brick halfway up',
        75  => 'Nearly complete, mortar joints tooled',
        100 => 'All stone/brick installed, cleaned, sealed',
    ],
    'finishes' => [
        0   => 'No finishes',
        25  => 'Paint started, trim being installed',
        50  => 'Cabinets going in, electrical trim started',
        75  => 'Countertops installed, plumbing fixtures in',
        100 => 'All finishes complete except flooring',
    ],
    'final_mep' => [
        0   => 'Final MEP not started',
        25  => 'Fixtures and outlets started',
        50  => 'HVAC trim in progress',
        75  => 'Most fixtures installed',
        100 => 'Final MEP complete',
    ],
    'flooring' => [
        0   => 'Flooring not ready',
        25  => 'Subfloor prepped, underlayment down',
        50  => 'Flooring materials onsite, acclimating',
        75  => 'Flooring partially installed',
        100 => 'Flooring fully installed, finished',
    ],
];
