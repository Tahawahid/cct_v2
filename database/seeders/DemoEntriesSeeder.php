<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Services\ClientTransferService;
use App\Services\Cpe\CpeProgressionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DemoEntriesSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CpeSeeder::class);

        /** @var ClientTransferService $transferService */
        $transferService = app(ClientTransferService::class);
        /** @var CpeProgressionService $progressionService */
        $progressionService = app(CpeProgressionService::class);

        $today = Carbon::today();

        $entries = [
            // ---- CURRENT CLIENTS (5 realistic builds at different stages & due dates) ----
            [
                'name'                     => 'Oakridge Custom Residence',
                'site_address'             => '16594 22 Ave, Surrey, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'current_clients',
                'due_date'                 => $today->copy()->subDays(2)->toDateString(), // Overdue
                'current_stage'            => 'drywall',
                'current_stage_completion' => 75,
                'work_activity_level'      => 'high',
                'materials_status'         => 'strong_for_current_stage',
                'builder_type'             => 'established_builder',
                'stories'                  => 'standard_2_story',
                'square_footage'           => '3500_5000',
                'lot_type'                 => 'flat_urban_lot',
                'neighborhood_type'        => 'suburban_subdivision',
                'architectural_complexity' => 'moderate',
                'sales_stage'              => 'estimation',
                'met_with_owner'           => true,
                'project_value'            => 48500.00,
                'contacts' => [
                    ['role' => 'builder', 'name' => 'Gurjot Gill', 'phone' => '7788825707', 'email' => 'gurjot@woodcresthomes.ca', 'is_primary' => true],
                    ['role' => 'designer', 'name' => 'Sarah Lin', 'phone' => '6045554120', 'email' => 'sarah@lininteriors.ca', 'is_primary' => false],
                ],
                'notes' => [
                    '<p><b>Met on site:</b> Builder wants <i>wide-plank European white oak</i> across main &amp; upper floors.</p>',
                    '<ul><li>Bring 3 matte finish samples</li><li>Confirm stair nosing profile</li><li>Estimate due before paint starts</li></ul>',
                ],
                'calls' => [
                    ['answered' => true, 'outcome' => 'Scheduled site walkthrough', 'days_ago' => 6, 'notes' => 'Confirmed drywall mudding almost finished.'],
                ],
            ],
            [
                'name'                     => 'White Rock Marine View',
                'site_address'             => '15211 Marine Dr, White Rock, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'current_clients',
                'due_date'                 => $today->toDateString(), // Due Today
                'current_stage'            => 'finishes',
                'current_stage_completion' => 50,
                'work_activity_level'      => 'medium',
                'materials_status'         => 'for_future_stage',
                'builder_type'             => 'luxury_custom_builder',
                'stories'                  => 'three_story',
                'square_footage'           => '5000_7000',
                'lot_type'                 => 'steep_slope',
                'neighborhood_type'        => 'waterfront_estate',
                'architectural_complexity' => 'modern',
                'sales_stage'              => 'invoice',
                'met_with_owner'           => true,
                'project_value'            => 72000.00,
                'contacts' => [
                    ['role' => 'owner', 'name' => 'David & Claire Chen', 'phone' => '6045558891', 'email' => 'dchen@pacificview.ca', 'is_primary' => true],
                    ['role' => 'other', 'role_label' => 'Project Architect', 'name' => 'Victor Eric', 'phone' => '6045553300', 'email' => 'victor@vedesign.ca', 'is_primary' => false],
                ],
                'notes' => [
                    '<p><b>Approved quote ($72,000):</b> Herringbone oak in living room + luxury vinyl in basement suite.</p><p><u>50% deposit invoice</u> ready to send today.</p>',
                ],
                'calls' => [
                    ['answered' => true, 'outcome' => 'Approved samples', 'days_ago' => 3, 'notes' => 'Owners signed off on sample board #4.'],
                ],
            ],
            [
                'name'                     => 'Steveston Modern Duplex',
                'site_address'             => '11200 Caravel Ct, Richmond, BC',
                'building_type'            => 'multiplex',
                'number_of_units'          => 2,
                'bucket'                   => 'current_clients',
                'due_date'                 => $today->copy()->addDays(3)->toDateString(), // Due This Week
                'current_stage'            => 'insulation',
                'current_stage_completion' => 50,
                'work_activity_level'      => 'high',
                'materials_status'         => 'for_current_stage',
                'builder_type'             => 'volume_builder',
                'stories'                  => 'standard_2_story',
                'square_footage'           => '3500_5000',
                'lot_type'                 => 'flat_urban_lot',
                'neighborhood_type'        => 'established_neighborhood',
                'architectural_complexity' => 'basic_l_shape',
                'sales_stage'              => 'met_owner',
                'met_with_owner'           => true,
                'project_value'            => 54000.00,
                'contacts' => [
                    ['role' => 'developer', 'name' => 'Gurjit Sandhu', 'phone' => '6043498333', 'email' => 'gurjit@orbitsphere.ca', 'is_primary' => true],
                    ['role' => 'contractor', 'name' => 'Chan', 'phone' => '6045552190', 'email' => null, 'is_primary' => false],
                ],
                'notes' => [
                    '<p>Both duplex units using identical engineered oak spec—good volume margin.</p>',
                ],
            ],
            [
                'name'                     => 'Burnaby Heights Triplex',
                'site_address'             => '6363 Sperling Ave, Burnaby, BC',
                'building_type'            => 'multiplex',
                'number_of_units'          => 3,
                'bucket'                   => 'current_clients',
                'due_date'                 => null,
                'due_stage_trigger'        => 'drywall',
                'current_stage'            => 'windows',
                'current_stage_completion' => 75,
                'work_activity_level'      => 'medium',
                'materials_status'         => 'for_current_stage',
                'builder_type'             => 'small_builder',
                'stories'                  => 'three_story',
                'square_footage'           => '3500_5000',
                'lot_type'                 => 'moderate_slope',
                'neighborhood_type'        => 'urban_infill',
                'architectural_complexity' => 'multi_level_split',
                'sales_stage'              => 'met_owner',
                'met_with_owner'           => false,
                'project_value'            => 61500.00,
                'contacts' => [
                    ['role' => 'builder', 'name' => 'Harman Gill', 'phone' => '6044350745', 'email' => 'harman@heightsbuild.ca', 'is_primary' => true],
                ],
                'notes' => [
                    '<p>Set to <b>auto-reappear when Drywall starts</b>. Windows nearly sealed.</p>',
                ],
            ],
            [
                'name'                     => 'South Surrey Estate',
                'site_address'             => '16717 20 Ave, Surrey, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'current_clients',
                'due_date'                 => $today->copy()->addDays(6)->toDateString(),
                'current_stage'            => 'flooring',
                'current_stage_completion' => 25,
                'work_activity_level'      => 'very_high',
                'materials_status'         => 'strong_for_current_stage',
                'builder_type'             => 'established_builder',
                'stories'                  => 'standard_2_story',
                'square_footage'           => '2500_3500',
                'lot_type'                 => 'flat_urban_lot',
                'neighborhood_type'        => 'suburban_subdivision',
                'architectural_complexity' => 'moderate',
                'sales_stage'              => 'installation',
                'met_with_owner'           => true,
                'project_value'            => 39800.00,
                'contacts' => [
                    ['role' => 'builder', 'name' => 'Marathon Homes', 'phone' => '6045386300', 'email' => 'projects@marathonhomes.ca', 'is_primary' => true],
                    ['role' => 'other', 'role_label' => 'Site Supervisor', 'name' => 'Malkit Singh', 'phone' => '6045185400', 'email' => null, 'is_primary' => false],
                ],
                'notes' => [
                    '<p>Subfloor prepped and leveled. <b>Install crew starts Monday 8:00 AM.</b></p>',
                ],
            ],

            // ---- CALLING SYSTEM (4 leads, CPE-synced) ----
            [
                'name'                     => 'Clayton Hill Custom Build',
                'site_address'             => '18228 Clayton Hill Dr, Surrey, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'calling_system',
                'due_date'                 => $today->toDateString(),
                'current_stage'            => 'cladding',
                'current_stage_completion' => 50,
                'work_activity_level'      => 'medium',
                'builder_type'             => 'small_builder',
                'stories'                  => 'standard_2_story',
                'square_footage'           => '2500_3500',
                'call_urgency'             => 8,
                'contacts' => [
                    ['role' => 'builder', 'name' => 'Deepak Sharma', 'phone' => '6048686169', 'email' => null, 'is_primary' => true],
                ],
                'notes' => [
                    '<p>Left voicemail twice—try calling mid-morning before noon.</p>',
                ],
                'calls' => [
                    ['answered' => false, 'outcome' => 'No answer / Voicemail', 'days_ago' => 4, 'notes' => 'Left intro voicemail.'],
                    ['answered' => false, 'outcome' => 'No answer', 'days_ago' => 2, 'notes' => 'Rang out.'],
                ],
            ],
            [
                'name'                     => 'Kerrisdale Heritage Infill',
                'site_address'             => '2292 W 33rd Ave, Vancouver, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'calling_system',
                'due_date'                 => $today->copy()->addDay()->toDateString(),
                'current_stage'            => 'mep_rough_in',
                'current_stage_completion' => 75,
                'work_activity_level'      => 'low',
                'builder_type'             => 'luxury_custom_builder',
                'visible_bottlenecks'      => ['access_problems'],
                'stories'                  => 'three_story',
                'square_footage'           => '3500_5000',
                'neighborhood_type'        => 'luxury_custom',
                'architectural_complexity' => 'heritage_style',
                'call_urgency'             => 7,
                'contacts' => [
                    ['role' => 'developer', 'name' => 'Ray Sandhu (Gaijo Homes)', 'phone' => '6048059251', 'email' => 'ray@gaijohomes.ca', 'is_primary' => true],
                ],
                'notes' => [
                    '<p>High-end custom build—has <i>multiple active projects</i> across Vancouver &amp; Richmond.</p>',
                ],
            ],
            [
                'name'                     => 'Langley Willoughby Townhomes',
                'site_address'             => '20465 69 Ave, Langley, BC',
                'building_type'            => 'townhomes',
                'number_of_units'          => 4,
                'bucket'                   => 'calling_system',
                'due_date'                 => $today->copy()->addDays(2)->toDateString(),
                'current_stage'            => 'framing',
                'current_stage_completion' => 75,
                'work_activity_level'      => 'high',
                'builder_type'             => 'volume_builder',
                'stories'                  => 'three_story',
                'square_footage'           => '3500_5000',
                'call_urgency'             => 9,
                'contacts' => [
                    ['role' => 'developer', 'name' => 'Tony Bal', 'phone' => '6048398671', 'email' => 'tony@woodhilldev.ca', 'is_primary' => true],
                    ['role' => 'contractor', 'name' => 'Robby Nijjar', 'phone' => '7788613097', 'email' => null, 'is_primary' => false],
                ],
                'notes' => [
                    '<ul><li>4-unit townhome block</li><li>Great opportunity for full package bid</li></ul>',
                ],
            ],
            [
                'name'                     => 'Ladner Family Residence',
                'site_address'             => '5006 45 Ave, Delta, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'calling_system',
                'due_date'                 => null,
                'current_stage'            => 'roofing',
                'current_stage_completion' => 50,
                'work_activity_level'      => 'medium',
                'builder_type'             => 'owner_builder',
                'stories'                  => 'bungalow',
                'square_footage'           => '1500_2000',
                'call_urgency'             => 5,
                'contacts' => [
                    ['role' => 'owner', 'name' => 'Manau Developments', 'phone' => '7789993633', 'email' => null, 'is_primary' => true],
                ],
                'notes' => [
                    '<p>Spotted roofing crew onsite. Owner-builder managing trades directly.</p>',
                ],
            ],

            // ---- VISIT IN PERSON (3 leads, CPE-synced) ----
            [
                'name'                     => 'Panorama Ridge New Build',
                'site_address'             => '13242 56 Ave, Surrey, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'visit_in_person',
                'due_date'                 => $today->copy()->addDays(1)->toDateString(),
                'current_stage'            => 'building_wrap',
                'current_stage_completion' => 75,
                'work_activity_level'      => 'medium',
                'builder_type'             => 'established_builder',
                'stories'                  => 'standard_2_story',
                'square_footage'           => '2500_3500',
                'contacts' => [
                    ['role' => 'builder', 'name' => 'Paul Dhillon', 'phone' => '6046182727', 'email' => null, 'is_primary' => true],
                ],
                'notes' => [
                    '<p>No sign with phone on fence—drop by in morning when crew arrives.</p>',
                ],
            ],
            [
                'name'                     => 'Newton Laneway + Main House',
                'site_address'             => '13105 56 Ave, Surrey, BC',
                'building_type'            => 'laneway',
                'number_of_units'          => 2,
                'bucket'                   => 'visit_in_person',
                'due_date'                 => $today->copy()->addDays(4)->toDateString(),
                'current_stage'            => 'framing',
                'current_stage_completion' => 50,
                'work_activity_level'      => 'low',
                'builder_type'             => 'owner_builder',
                'visible_bottlenecks'      => ['material_money_shortage'],
                'stories'                  => 'standard_2_story',
                'square_footage'           => '2000_2500',
                'contacts' => [
                    ['role' => 'owner', 'name' => 'Amarjit Dhillon', 'phone' => '4379291831', 'email' => null, 'is_primary' => true],
                ],
                'notes' => [
                    '<p>Close to Panorama Ridge site—can group both visits in one trip.</p>',
                ],
            ],
            [
                'name'                     => 'Anchor Homes — Princess St',
                'site_address'             => '237 Princess St, New Westminster, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'visit_in_person',
                'due_date'                 => $today->copy()->addDays(5)->toDateString(),
                'current_stage'            => 'windows',
                'current_stage_completion' => 50,
                'work_activity_level'      => 'medium',
                'builder_type'             => 'small_builder',
                'contacts' => [
                    ['role' => 'builder', 'name' => 'Anchor Homes', 'phone' => '6045559012', 'email' => 'info@anchorhomes.ca', 'is_primary' => true],
                ],
                'notes' => [
                    '<p>Windows going in this week. Drop off flooring brochure pack.</p>',
                ],
            ],

            // ---- WAIT FOR DEVELOPMENT (2 static timer leads) ----
            [
                'name'                     => 'Granville Ave Cleared Lot',
                'site_address'             => '11660 Granville Ave, Richmond, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'wait_for_development',
                'wait_months'              => 3,
                'current_stage'            => 'excavation',
                'current_stage_completion' => 0,
                'contacts' => [
                    ['role' => 'owner', 'name' => 'Sunny', 'phone' => '7789961191', 'email' => null, 'is_primary' => true],
                ],
                'notes' => [
                    '<p>Old house demolished, development permit posted. <i>Recheck in 3 months.</i></p>',
                ],
            ],
            [
                'name'                     => 'Crescent Beach Redevelopment',
                'site_address'             => '5402 Crescent Dr, Delta, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'wait_for_development',
                'wait_months'              => 6,
                'contacts' => [
                    ['role' => 'other', 'role_label' => 'Realtor / Land Rep', 'name' => 'Jason Bajwa', 'phone' => '7783224351', 'email' => 'jason@justambienthomes.ca', 'is_primary' => true],
                ],
                'notes' => [
                    '<p>Waiting on city rezoning sign-off before excavation.</p>',
                ],
            ],

            // ---- FUTURE CLIENTS (2 static builder relationships) ----
            [
                'name'                     => 'Bravada Homes (Repeat Builder)',
                'site_address'             => '15298 Victoria Ave, White Rock, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'future',
                'builder_type'             => 'established_builder',
                'contacts' => [
                    ['role' => 'builder', 'name' => 'Bravada Homes', 'phone' => '7788384406', 'email' => 'builds@bravadahomes.ca', 'is_primary' => true],
                ],
                'notes' => [
                    '<p>Current project already had flooring locked in, but <b>wants quotes for Q2 starts</b> in White Rock &amp; Delta.</p>',
                ],
            ],
            [
                'name'                     => 'Pandher Properties Portfolio',
                'site_address'             => '11823 82 Ave, Surrey, BC',
                'building_type'            => 'multiplex',
                'number_of_units'          => 2,
                'bucket'                   => 'future',
                'builder_type'             => 'volume_builder',
                'contacts' => [
                    ['role' => 'developer', 'name' => 'Pandher Properties', 'phone' => '6045557744', 'email' => 'projects@pandherproperties.ca', 'is_primary' => true],
                ],
                'notes' => [
                    '<p>High-volume local developer (4+ lots/year). Keep warm for upcoming permit releases.</p>',
                ],
            ],

            // ---- ENTRIES (1 newly spotted unsorted entry) ----
            [
                'name'                     => 'Guildford Infill Sighting',
                'site_address'             => '10029 100 Ave, Surrey, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'entries',
                'current_stage'            => 'foundation',
                'current_stage_completion' => 50,
                'contacts' => [],
                'notes' => [
                    '<p>Quick drive-by entry—concrete foundation poured, no builder sign up yet.</p>',
                ],
            ],

            // ---- TRASHED (1 archived/completed-elsewhere site) ----
            [
                'name'                     => 'Williams Rd Spec Home',
                'site_address'             => '11433 Williams Rd, Richmond, BC',
                'building_type'            => 'sfd',
                'number_of_units'          => 1,
                'bucket'                   => 'trashed',
                'current_stage'            => 'flooring',
                'current_stage_completion' => 100,
                'contacts' => [],
                'notes' => [
                    '<p>Flooring already installed &amp; listed for sale—archived.</p>',
                ],
            ],
        ];

        foreach ($entries as $item) {
            $exists = Client::withTrashed()
                ->where('name', $item['name'])
                ->where('site_address', $item['site_address'])
                ->exists();

            if ($exists) {
                continue;
            }

            $bucket = $item['bucket'];
            $waitMonths = $item['wait_months'] ?? null;
            $contacts = $item['contacts'] ?? [];
            $notes = $item['notes'] ?? [];
            $calls = $item['calls'] ?? [];

            $client = Client::query()->create([
                'name'                     => $item['name'],
                'site_address'             => $item['site_address'],
                'building_type'            => $item['building_type'] ?? null,
                'number_of_units'          => $item['number_of_units'] ?? 1,
                'bucket'                   => 'entries',
                'due_date'                 => $item['due_date'] ?? null,
                'due_stage_trigger'        => $item['due_stage_trigger'] ?? null,
                'current_stage'            => $item['current_stage'] ?? null,
                'current_stage_completion' => $item['current_stage_completion'] ?? null,
                'work_activity_level'      => $item['work_activity_level'] ?? null,
                'materials_status'         => $item['materials_status'] ?? null,
                'builder_type'             => $item['builder_type'] ?? null,
                'visible_bottlenecks'      => $item['visible_bottlenecks'] ?? [],
                'stories'                  => $item['stories'] ?? null,
                'square_footage'           => $item['square_footage'] ?? null,
                'lot_type'                 => $item['lot_type'] ?? null,
                'neighborhood_type'        => $item['neighborhood_type'] ?? null,
                'architectural_complexity' => $item['architectural_complexity'] ?? null,
                'sales_stage'              => $item['sales_stage'] ?? 'met_owner',
                'met_with_owner'           => $item['met_with_owner'] ?? null,
                'project_value'            => $item['project_value'] ?? null,
                'call_urgency'             => $item['call_urgency'] ?? null,
                'last_observed_at'         => filled($item['current_stage'] ?? null) ? now()->subDays(rand(1, 5)) : null,
            ]);

            foreach ($contacts as $idx => $contact) {
                $client->contacts()->create([
                    'role'       => $contact['role'] ?? 'builder',
                    'role_label' => $contact['role_label'] ?? null,
                    'name'       => $contact['name'] ?? null,
                    'phone'      => $contact['phone'] ?? null,
                    'email'      => $contact['email'] ?? null,
                    'is_primary' => $contact['is_primary'] ?? ($idx === 0),
                    'sort_order' => $idx,
                ]);
            }

            foreach ($notes as $body) {
                $client->notes()->create([
                    'context' => 'entry',
                    'body'    => $body,
                ]);
            }

            $observation = null;
            if (filled($client->current_stage)) {
                $observation = $client->observations()->create([
                    'source'                    => 'demo_seed',
                    'observed_at'               => now(),
                    'observed_stage'            => $client->current_stage,
                    'observed_stage_completion' => (int) ($client->current_stage_completion ?? 0),
                    'input_snapshot'            => $client->toCpeInput(),
                ]);

                $progressionService->captureAnchor($client);
            }

            if ($bucket !== 'entries') {
                $transferService->transfer(
                    client: $client,
                    toBucket: $bucket,
                    source: 'demo_seed',
                    reason: 'Seeded demo record.',
                    observation: $observation,
                    waitMonths: $waitMonths,
                );
            }

            // Seed realistic call history AFTER bucket transfer so cycle counters align
            if ($calls !== [] && $bucket !== 'trashed') {
                $freshClient = $client->fresh();
                $primaryContact = $freshClient->contacts()->first();
                $missed = 0;
                $lastCalledAt = null;

                foreach ($calls as $call) {
                    $calledAt = now()->subDays((int) ($call['days_ago'] ?? 1));
                    $answered = (bool) ($call['answered'] ?? false);
                    if (! $answered) {
                        $missed++;
                    }
                    if ($lastCalledAt === null || $calledAt->gt($lastCalledAt)) {
                        $lastCalledAt = $calledAt;
                    }

                    $freshClient->calls()->create([
                        'contact_id'   => $primaryContact?->id,
                        'direction'    => 'outbound',
                        'answered'     => $answered,
                        'outcome'      => $call['outcome'] ?? null,
                        'phone_dialed' => $primaryContact?->phone,
                        'notes'        => $call['notes'] ?? null,
                        'called_at'    => $calledAt,
                    ]);
                }

                $freshClient->forceFill([
                    'call_count'        => count($calls),
                    'missed_call_count' => $missed,
                    'last_called_at'    => $lastCalledAt,
                ])->save();
            }
        }
    }
}
