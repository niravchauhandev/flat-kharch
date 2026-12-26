<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Services\CloudStorageService;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CloudStorageServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function enableBackblazeConfig(): void
    {
        config([
            'filesystems.upload_driver' => 'b2',
            'filesystems.disks.b2.key_id' => 'test-key-id',
            'filesystems.disks.b2.application_key' => 'test-application-key',
            'filesystems.disks.b2.bucket_id' => 'bucket-123',
            'filesystems.disks.b2.bucket_name' => 'flat-kharch-uploads-2027',
            'filesystems.disks.b2.signed_url_ttl' => 3600,
            'filesystems.disks.b2.timeout' => 15,
        ]);
    }

    public function test_upload_signed_url_and_delete_work_with_backblaze_b2(): void
    {
        $this->enableBackblazeConfig();

        Http::fake([
            'https://api.backblazeb2.com/b2api/v2/b2_authorize_account' => Http::response([
                'apiUrl' => 'https://api001.backblazeb2.com',
                'authorizationToken' => 'account-auth-token',
                'downloadUrl' => 'https://f001.backblazeb2.com',
                'allowed' => ['bucketId' => 'bucket-123'],
            ], 200),
            'https://api001.backblazeb2.com/b2api/v2/b2_get_upload_url' => Http::response([
                'uploadUrl' => 'https://pod-001.backblazeb2.com/upload',
                'authorizationToken' => 'upload-auth-token',
            ], 200),
            'https://pod-001.backblazeb2.com/upload' => Http::response([
                'fileId' => 'file-id-abc',
            ], 200),
            'https://api001.backblazeb2.com/b2api/v2/b2_get_download_authorization' => Http::response([
                'authorizationToken' => 'download-auth-token',
            ], 200),
            'https://api001.backblazeb2.com/b2api/v2/b2_list_file_versions' => Http::response([
                'files' => [
                    [
                        'fileId' => 'file-id-abc',
                        'fileName' => 'uploads/bills/sample_receipt.jpg',
                    ],
                ],
            ], 200),
            'https://api001.backblazeb2.com/b2api/v2/b2_delete_file_version' => Http::response([
                'fileId' => 'file-id-abc',
            ], 200),
        ]);

        $service = app(CloudStorageService::class);
        $file = UploadedFile::fake()->create('receipt.jpg', 20, 'image/jpeg');

        $storedName = $service->storeUploadedFile($file, 'uploads/bills', 'bill');
        $this->assertStringEndsWith('.jpg', $storedName);
        $this->assertFileDoesNotExist(public_path('uploads/bills/' . $storedName));

        Http::assertSent(function ($request) use ($storedName) {
            return $request->url() === 'https://pod-001.backblazeb2.com/upload'
                && $request->hasHeader('Authorization', 'upload-auth-token')
                && $request->hasHeader('X-Bz-File-Name', 'uploads/bills/' . $storedName)
                && $request->hasHeader('X-Bz-Content-Sha1');
        });

        $signedUrl = $service->getFileUrl('uploads/bills', 'sample_receipt.jpg');
        $this->assertStringContainsString('https://f001.backblazeb2.com/file/flat-kharch-uploads-2027/uploads/bills/sample_receipt.jpg?Authorization=download-auth-token', $signedUrl);

        $expense = new Expense(['bill_image' => 'sample_receipt.jpg']);
        $this->assertSame($signedUrl, $expense->bill_image_url);

        $service->deleteFile('uploads/bills', 'sample_receipt.jpg');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api001.backblazeb2.com/b2api/v2/b2_delete_file_version'
                && $request['fileId'] === 'file-id-abc'
                && $request['fileName'] === 'uploads/bills/sample_receipt.jpg';
        });
    }

    public function test_webp_uploads_are_rejected_before_cloud_call(): void
    {
        $this->enableBackblazeConfig();
        Http::fake();

        $service = app(CloudStorageService::class);
        $file = UploadedFile::fake()->create('photo.webp', 100, 'image/webp');

        $this->expectException(Exception::class);
        $service->storeUploadedFile($file, 'uploads/bills', 'bill');
    }

    public function test_local_fallback_works_when_driver_is_local(): void
    {
        config(['filesystems.upload_driver' => 'local']);

        $service = app(CloudStorageService::class);
        $file = UploadedFile::fake()->create('local_receipt.pdf', 20, 'application/pdf');

        $storedName = $service->storeUploadedFile($file, 'uploads/bills', 'bill');
        $fullPath = public_path('uploads/bills/' . $storedName);

        $this->assertFileExists($fullPath);
        $this->assertSame(asset('uploads/bills/' . $storedName), $service->getFileUrl('uploads/bills', $storedName));

        $service->deleteFile('uploads/bills', $storedName);
        $this->assertFileDoesNotExist($fullPath);
    }
}
