<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FcmToken;
use App\Models\User;
use App\Services\ExpenseService;
use App\Services\FcmService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FcmPushTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_register_reassign_and_remove_fcm_token(): void
    {
        $userA = User::factory()->create(['status' => 1, 'is_active' => 1]);
        $userB = User::factory()->create(['status' => 1, 'is_active' => 1]);
        $fakeToken = str_repeat('a1b2c3d4e5', 4) . '_device_token';

        Sanctum::actingAs($userA);

        $this->postJson('/api/notifications/fcm-token', [
            'token'       => $fakeToken,
            'device_type' => FcmToken::DEVICE_ANDROID,
            'device_name' => 'Redmi Note 13',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.device_type', FcmToken::DEVICE_ANDROID)
            ->assertJsonPath('data.fcm_enabled', false);

        $this->assertDatabaseHas('fcm_tokens', [
            'user_id'     => $userA->id,
            'device_type' => FcmToken::DEVICE_ANDROID,
            'status'      => FcmToken::STATUS_ACTIVE,
        ]);

        // Re-login on same device switches ownership cleanly
        Sanctum::actingAs($userB);

        $this->postJson('/api/notifications/fcm-token', [
            'token'       => $fakeToken,
            'device_type' => FcmToken::DEVICE_ANDROID,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame(1, FcmToken::count());
        $this->assertDatabaseHas('fcm_tokens', [
            'user_id' => $userB->id,
            'status'  => FcmToken::STATUS_ACTIVE,
        ]);

        // Logout removes token (marks inactive)
        $this->postJson('/api/notifications/fcm-token/remove', [
            'token' => $fakeToken,
        ])
            ->assertOk()
            ->assertJsonPath('data.removed', true);

        $this->assertDatabaseHas('fcm_tokens', [
            'user_id' => $userB->id,
            'status'  => FcmToken::STATUS_INACTIVE,
        ]);
    }

    public function test_fcm_token_endpoints_require_auth_and_validate_token(): void
    {
        $this->postJson('/api/notifications/fcm-token', [
            'token' => 'short',
        ])->assertUnauthorized();

        $user = User::factory()->create(['status' => 1, 'is_active' => 1]);
        Sanctum::actingAs($user);

        $this->postJson('/api/notifications/fcm-token', [
            'token' => 'too-short',
        ])->assertStatus(422);
    }

    public function test_fcm_service_sends_http_v1_payload_and_deactivates_unregistered_token(): void
    {
        $user = User::factory()->create(['status' => 1, 'is_active' => 1]);
        $validToken = 'valid_fcm_device_token_' . str_repeat('x', 20);
        $staleToken = 'stale_fcm_device_token_' . str_repeat('y', 20);

        $service = app(FcmService::class);
        $service->registerToken($user->id, $validToken, FcmToken::DEVICE_ANDROID);
        $service->registerToken($user->id, $staleToken, FcmToken::DEVICE_WEB);

        $keyOptions = [
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ];
        $privateKeyResource = openssl_pkey_new($keyOptions);
        if ($privateKeyResource === false) {
            $phpDir = dirname(PHP_BINARY);
            foreach ([
                $phpDir . '/extras/ssl/openssl.cnf',
                $phpDir . '/extras/openssl/openssl.cnf',
            ] as $candidate) {
                if (file_exists($candidate)) {
                    $keyOptions['config'] = $candidate;
                    $privateKeyResource = openssl_pkey_new($keyOptions);
                    break;
                }
            }
        }
        $this->assertNotFalse($privateKeyResource, 'Failed to generate test RSA key.');

        $privateKeyPem = '';
        $exported = openssl_pkey_export($privateKeyResource, $privateKeyPem, null, $keyOptions);
        $this->assertTrue($exported, 'Failed to export test RSA key.');

        $serviceAccountJson = json_encode([
            'project_id'   => 'flat-kharch',
            'client_email' => 'firebase-adminsdk-test@flat-kharch.iam.gserviceaccount.com',
            'private_key'  => $privateKeyPem,
        ]);

        config()->set('services.firebase.enabled', true);
        config()->set('services.firebase.credentials_base64', base64_encode($serviceAccountJson));
        Cache::forget('flat_kharch_fcm_access_token');

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'mock-oauth-access-token',
                'expires_in'   => 3600,
            ], 200),
            'https://fcm.googleapis.com/v1/projects/flat-kharch/messages:send' => function ($request) use ($staleToken) {
                $sentToken = $request->data()['message']['token'] ?? '';
                if ($sentToken === $staleToken) {
                    return Http::response([
                        'error' => [
                            'code'    => 404,
                            'status'  => 'NOT_FOUND',
                            'message' => 'Requested entity was not found.',
                            'details' => [
                                ['errorCode' => 'UNREGISTERED'],
                            ],
                        ],
                    ], 404);
                }

                return Http::response([
                    'name' => 'projects/flat-kharch/messages/12345',
                ], 200);
            },
        ]);

        $stats = $service->sendToUsers(
            [$user->id],
            'New Expense Added',
            'Nirav added ₹120 for Milk',
            ['type' => 'expense_added'],
            '/expenses'
        );

        $this->assertTrue($stats['configured']);
        $this->assertSame(2, $stats['total']);
        $this->assertSame(1, $stats['sent']);
        $this->assertSame(1, $stats['failed']);
        $this->assertSame(1, $stats['deactivated']);

        $this->assertDatabaseHas('fcm_tokens', [
            'token_hash' => hash('sha256', $validToken),
            'status'     => FcmToken::STATUS_ACTIVE,
        ]);
        $this->assertDatabaseHas('fcm_tokens', [
            'token_hash' => hash('sha256', $staleToken),
            'status'     => FcmToken::STATUS_INACTIVE,
        ]);

        Http::assertSent(function ($request) use ($validToken) {
            return $request->url() === 'https://fcm.googleapis.com/v1/projects/flat-kharch/messages:send'
                && ($request->data()['message']['token'] ?? '') === $validToken
                && ($request->data()['message']['notification']['title'] ?? '') === 'New Expense Added'
                && ($request->data()['message']['webpush']['headers']['Urgency'] ?? '') === 'high'
                && ($request->data()['message']['webpush']['fcm_options']['link'] ?? '') === 'https://flat-kharch.vercel.app/expenses';
        });
    }

    public function test_fcm_service_is_safe_noop_when_disabled(): void
    {
        $user = User::factory()->create(['status' => 1, 'is_active' => 1]);
        $service = app(FcmService::class);
        $service->registerToken($user->id, 'disabled_mode_token_' . str_repeat('z', 20));

        config()->set('services.firebase.enabled', false);
        Http::fake();

        $stats = $service->sendToUsers([$user->id], 'Test', 'Body');

        $this->assertFalse($stats['configured']);
        $this->assertSame(0, $stats['sent']);
        Http::assertNothingSent();
    }

    public function test_creating_expense_notifies_other_active_members_and_triggers_fcm_push(): void
    {
        $actor = User::factory()->create(['name' => 'Member One', 'status' => 1, 'is_active' => 1]);
        $memberB = User::factory()->create(['name' => 'Member Two', 'status' => 1, 'is_active' => 1]);
        $inactiveMember = User::factory()->create(['name' => 'Inactive Member', 'status' => 2, 'is_active' => 0]);

        $category = ExpenseCategory::create([
            'name'          => 'Milk & Dairy',
            'category_type' => ExpenseCategory::CATEGORY_TYPE_VARIABLE,
            'status'        => ExpenseCategory::STATUS_ACTIVE,
        ]);

        $fcmMock = \Mockery::mock(FcmService::class);
        $fcmMock->shouldReceive('sendToUsers')
            ->once()
            ->withArgs(function ($userIds, $title, $body, $data, $actionUrl) use ($memberB, $actor, $inactiveMember) {
                $ids = collect($userIds)->map(fn ($id) => (int) $id)->all();
                return in_array($memberB->id, $ids, true)
                    && !in_array($actor->id, $ids, true)
                    && !in_array($inactiveMember->id, $ids, true)
                    && $title === 'New Expense: ₹120'
                    && str_contains($body, 'Member One added "Amul Milk"')
                    && $actionUrl === '/expenses'
                    && ($data['type'] ?? '') === (string) AppNotification::TYPE_EXPENSE_ADDED;
            })
            ->andReturn(['configured' => true, 'total' => 1, 'sent' => 1, 'failed' => 0, 'deactivated' => 0]);

        $this->app->instance(FcmService::class, $fcmMock);

        $expense = app(ExpenseService::class)->createExpense([
            'title'          => 'Amul Milk',
            'total_amount'   => 120,
            'category_id'    => $category->id,
            'paid_by'        => $actor->id,
            'expense_date'   => '2026-12-27',
            'payment_source' => Expense::PAYMENT_SOURCE_PERSONAL,
            'payment_mode'   => Expense::PAYMENT_MODE_UPI,
            'split_type'     => Expense::SPLIT_TYPE_EQUAL,
        ], null, $actor->id);

        $this->assertNotNull($expense);

        $this->assertDatabaseHas('app_notifications', [
            'user_id'           => $memberB->id,
            'notification_type' => AppNotification::TYPE_EXPENSE_ADDED,
            'title'             => 'New Expense: ₹120',
            'reference_id'      => $expense->id,
            'action_url'        => '/expenses',
        ]);
        $this->assertDatabaseMissing('app_notifications', [
            'user_id'           => $actor->id,
            'notification_type' => AppNotification::TYPE_EXPENSE_ADDED,
        ]);
        $this->assertDatabaseMissing('app_notifications', [
            'user_id'           => $inactiveMember->id,
            'notification_type' => AppNotification::TYPE_EXPENSE_ADDED,
        ]);
    }
}
