<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\EntryImport;
use App\Models\EntryImportRow;
use Database\Seeders\CpeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class EntryImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CpeSeeder::class);
        $this->signInAdmin();
    }

    public function test_dummy_csv_template_downloads_cleanly_with_sample_rows(): void
    {
        $response = $this->get(route('entries.imports.template'));

        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('client_name,site_address,building_type', $csv);
        $this->assertStringContainsString('Oakwood Custom Home', $csv);
        $this->assertStringContainsString('Project Architect', $csv);
    }

    public function test_multiple_csv_uploads_combine_remaining_pending_rows_into_one_queue(): void
    {
        // 1. Upload Batch 1 with 10 rows
        $csv1Lines = ['client_name,site_address,contact_role,contact_custom_role,contact_name,contact_phone,current_stage,destination,notes'];
        for ($i = 1; $i <= 10; $i++) {
            $csv1Lines[] = "Batch1 Project {$i},\"{$i}00 Main St, Surrey, BC\",Builder,,Builder {$i},604555010{$i},Framing,Current Clients,Note for batch 1 row {$i}";
        }

        $file1 = UploadedFile::fake()->createWithContent('batch-1.csv', implode("\n", $csv1Lines));

        $this->post(route('entries.imports.store'), ['csv_file' => $file1])
            ->assertRedirect(route('entries.imports.index'));

        $import1 = EntryImport::first();
        $this->assertSame(10, $import1->total_rows);
        $this->assertSame(10, $import1->pending_count);

        // 2. Process 7 of the 10 rows through the Entry form
        $firstSeven = $import1->rows()->limit(7)->get();
        foreach ($firstSeven as $row) {
            $this->post(route('entries.store'), [
                'import_row_id' => $row->id,
                'after_save'    => 'next_import',
                'name'          => $row->normalized_data['name'],
                'site_address'  => $row->normalized_data['site_address'],
                'current_stage' => $row->normalized_data['current_stage'],
                'bucket'        => 'current_clients',
            ])->assertRedirect();
        }

        $import1->refresh();
        $this->assertSame(7, $import1->processed_rows);
        $this->assertSame(3, $import1->pending_count);
        $this->assertSame('active', $import1->status);

        // 3. Upload Batch 2 with 15 MORE rows -> combined pending must be 3 + 15 = 18!
        $csv2Lines = ['client_name,site_address,contact_role,contact_custom_role,contact_name,contact_phone,current_stage,destination'];
        for ($j = 1; $j <= 15; $j++) {
            $csv2Lines[] = "Batch2 Project {$j},\"{$j}50 King George Blvd, Surrey, BC\",Other,Site Manager,Mgr {$j},77855502{$j},Drywall,Calling System";
        }

        $file2 = UploadedFile::fake()->createWithContent('batch-2.csv', implode("\n", $csv2Lines));

        $this->post(route('entries.imports.store'), ['csv_file' => $file2])
            ->assertRedirect(route('entries.imports.index'));

        $this->assertSame(2, EntryImport::count());
        $this->assertSame(18, EntryImportRow::where('status', 'pending')->count());

        // Hub displays combined 18 pending count
        $this->get(route('entries.imports.index'))
            ->assertOk()
            ->assertSee('18 Pending Entries Remaining')
            ->assertSee('batch-1.csv')
            ->assertSee('batch-2.csv');

        // 4. Finish the remaining 3 rows of Batch 1 -> the 3rd save must roll directly into Batch 2 Row #1!
        $remainingBatch1 = $import1->pendingRows()->get();
        $this->assertCount(3, $remainingBatch1);

        $import2 = EntryImport::where('original_filename', 'batch-2.csv')->first();
        $firstRowOfBatch2 = $import2->pendingRows()->first();

        foreach ($remainingBatch1 as $idx => $row) {
            $resp = $this->post(route('entries.store'), [
                'import_row_id' => $row->id,
                'after_save'    => 'next_import',
                'name'          => $row->normalized_data['name'],
                'bucket'        => 'current_clients',
            ]);

            if ($idx === 2) {
                $resp->assertRedirect(route('entries.create', ['import_row' => $firstRowOfBatch2->id]));
            }
        }

        $import1->refresh();
        $this->assertSame('completed', $import1->status);
        $this->assertSame(0, $import1->pending_count);
        $this->assertSame(15, EntryImportRow::where('status', 'pending')->count());

        // 5. Verify pre-populated Entry form for Batch 2 Row #1 includes custom "Other" role label
        $this->get(route('entries.create', ['import_row' => $firstRowOfBatch2->id]))
            ->assertOk()
            ->assertSee('Batch2 Project 1')
            ->assertSee('Site Manager')
            ->assertSee('batch-2.csv');
    }

    public function test_skip_restore_and_delete_import_preserves_already_saved_clients(): void
    {
        $csv = "client_name,site_address\nAlpha Build,111 First St\nBeta Build,222 Second St";
        $file = UploadedFile::fake()->createWithContent('small.csv', $csv);

        $this->post(route('entries.imports.store'), ['csv_file' => $file])->assertRedirect();

        $import = EntryImport::first();
        [$row1, $row2] = $import->rows()->get()->all();

        // Save row 1 as a Client
        $this->post(route('entries.store'), [
            'import_row_id' => $row1->id,
            'name'          => 'Alpha Build',
            'site_address'  => '111 First St',
        ])->assertRedirect();

        // Skip then restore row 2
        $this->post(route('entries.imports.rows.skip', $row2))->assertRedirect();
        $this->assertSame('skipped', $row2->fresh()->status);

        $this->post(route('entries.imports.rows.restore', $row2))->assertRedirect();
        $this->assertSame('pending', $row2->fresh()->status);

        // Delete import session -> already-saved Client stays intact!
        $this->delete(route('entries.imports.destroy', $import))->assertRedirect();
        $this->assertSame(0, EntryImport::count());
        $this->assertSame(1, Client::where('name', 'Alpha Build')->count());
    }
}
