<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CpeMultiplierOption;
use App\Models\CpeSetting;
use App\Models\CpeStage;
use App\Services\Cpe\CpeProgressionService;
use Database\Seeders\CpeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CpeModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CpeSeeder::class);
        $this->signInAdmin();
    }

    public function test_all_cpe_module_tabs_render(): void
    {
        foreach (['settings', 'stages', 'multipliers', 'calibration'] as $tab) {
            $this->get(route('cpe.index', ['tab' => $tab]))
                ->assertOk()
                ->assertSee('Interactive CPE Simulator');
        }
    }

    public function test_updating_core_settings_persists_and_resyncs_active_clients(): void
    {
        $client = Client::create([
            'name'                     => 'Sync Target Build',
            'bucket'                   => 'current_clients',
            'current_stage'            => 'framing',
            'current_stage_completion' => 0,
        ]);

        $this->put(route('cpe.settings.update'), [
            'resync_after_save' => 1,
            'settings'          => [
                'total_project_days'     => 240,
                'flooring_start_percent' => 0.85,
                'unit_multiplier_rate'   => 0.25,
                'max_total_multiplier'   => 5.0,
                'calling_cooldown_hours' => 24,
            ],
        ])->assertRedirect(route('cpe.index', ['tab' => 'settings']));

        $this->assertEquals(240.0, (float) CpeSetting::where('key', 'total_project_days')->value('value'));
        $this->assertEquals(24.0, (float) CpeSetting::where('key', 'calling_cooldown_hours')->value('value'));
        $this->assertSame('synced', $client->fresh()->cpe_sync_status);
        $this->assertNotNull($client->fresh()->projected_flooring_date);
    }

    public function test_updating_stages_and_multipliers_persists(): void
    {
        $framing = CpeStage::where('stage_key', 'framing')->firstOrFail();

        $this->put(route('cpe.stages.update'), [
            'stages' => [
                $framing->id => [
                    'sequence'      => 3,
                    'label'         => 'Wood Framing',
                    'start_percent' => 15,
                    'end_percent'   => 36,
                    'active'        => 1,
                ],
            ],
        ])->assertRedirect(route('cpe.index', ['tab' => 'stages']));

        $framing->refresh();
        $this->assertSame('Wood Framing', $framing->label);
        $this->assertEquals(0.36, (float) $framing->end_percent);

        $ownerBuilder = CpeMultiplierOption::where('option_key', 'owner_builder')->firstOrFail();

        $this->put(route('cpe.multipliers.update'), [
            'options' => [
                $ownerBuilder->id => [
                    'label'      => 'Owner-Builder Custom',
                    'multiplier' => 1.55,
                    'active'     => 1,
                ],
            ],
        ])->assertRedirect(route('cpe.index', ['tab' => 'multipliers']));

        $ownerBuilder->refresh();
        $this->assertSame('Owner-Builder Custom', $ownerBuilder->label);
        $this->assertEquals(1.55, (float) $ownerBuilder->multiplier);
    }

    public function test_manual_sync_and_ml_corrections_csv_export(): void
    {
        $client = Client::create([
            'name'                     => 'Calibration Build',
            'bucket'                   => 'current_clients',
            'current_stage'            => 'framing',
            'current_stage_completion' => 50,
            'builder_type'             => 'owner_builder',
        ]);

        $this->post(route('cpe.sync-now'))->assertRedirect(route('cpe.index'));
        $this->assertSame('synced', $client->fresh()->cpe_sync_status);

        app(CpeProgressionService::class)->recordFieldCorrection(
            client: $client->fresh(),
            actualStageKey: 'roofing',
            actualCompletion: 25,
            notes: 'Ahead of schedule',
        );

        $this->get(route('cpe.index', ['tab' => 'calibration']))
            ->assertOk()
            ->assertSee('Calibration Build')
            ->assertSee('Roofing');

        $csv = $this->get(route('cpe.corrections.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('predicted_stage,predicted_stage_completion,actual_stage', $csv);
        $this->assertStringContainsString('framing,50,roofing,25', $csv);
    }
}
