<?php

namespace Tests\Feature\Storage;

use App\Modules\Storage\Models\BackupFile;
use App\Modules\Storage\Models\BackupSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ApiTestHelpers;
use Tests\TestCase;

class SnapshotDownloadSecurityTest extends TestCase
{
    use ApiTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useStatefulApi();
        $this->clearTestStorage();
    }

    public function test_download_sanitizes_unsafe_characters_in_the_file_name(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $snapshot = BackupSnapshot::factory()->create(['tenant_id' => $tenant->id]);
        $file = $this->fileFor($tenant->id, $snapshot->id, 'company/evil"name;filename=secret.txt');

        $response = $this->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files/'.$file->id.'/download')
            ->assertOk();

        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment; filename="evil_name_filename_secret.txt"', $disposition);
        $this->assertStringNotContainsString('evil"name', $disposition);
    }

    public function test_download_keeps_a_safe_file_name_unchanged(): void
    {
        [$user, $tenant] = $this->createCustomer();
        $this->actingAs($user);

        $snapshot = BackupSnapshot::factory()->create(['tenant_id' => $tenant->id]);
        $file = $this->fileFor($tenant->id, $snapshot->id, 'company/ledger.dat');

        $response = $this->getJson('/api/v1/snapshots/'.$snapshot->uuid.'/files/'.$file->id.'/download')
            ->assertOk();

        $this->assertStringContainsString('attachment; filename="ledger.dat"', (string) $response->headers->get('Content-Disposition'));
    }

    private function fileFor(int $tenantId, int $snapshotId, string $path): BackupFile
    {
        return BackupFile::factory()->create([
            'tenant_id' => $tenantId,
            'snapshot_id' => $snapshotId,
            'path' => $path,
            'size_bytes' => 0,
            'file_sha256' => hash('sha256', ''),
            'chunks_json' => [],
        ]);
    }
}
