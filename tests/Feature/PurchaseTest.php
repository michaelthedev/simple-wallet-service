<?php

use App\DTO\ProviderResult;
use App\DTO\SupplierWebhookData;
use App\Enums\BalanceType;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Interfaces\Providers\SupplierProviderI;
use App\Models\Purchase;
use App\Models\User;
use App\Services\Providers\MockSupplier;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;

const FAIL_NUMBER = '08000000001';
const TIMEOUT_NUMBER = '08000000002';
const PENDING_NUMBER = '08000000003';

beforeEach(function () {
    config(['demo.mock_supplier.webhook_secret' => 'supplier-secret']);
});

function customer(int $bonus = 50_000, int $cash = 100_000): User
{
    $user = User::factory()->create();
    $wallets = app(WalletService::class);

    if ($bonus > 0) {
        $wallets->credit($user->wallet, BalanceType::Bonus, $bonus, TransactionType::BonusCredit, 'Bonus');
    }

    if ($cash > 0) {
        $wallets->credit($user->wallet, BalanceType::Cash, $cash, TransactionType::Deposit, 'Deposit');
    }

    return $user;
}

function buy(User $user, array $overrides = [], ?string $key = 'key-1'): TestResponse
{
    $headers = $key === null ? [] : ['Idempotency-Key' => $key];

    return test()->actingAs($user, 'sanctum')->postJson('/api/purchases', [
        'product_code' => 'airtime-mtn',
        'amount' => 80_000,
        'recipient' => '08031234567',
        ...$overrides,
    ], $headers);
}

function balances(User $user): array
{
    return $user->wallet->fresh()->only('bonus_balance', 'cash_balance');
}

function sendSupplierWebhook(string $reference, string $status): TestResponse
{
    $body = json_encode(['data' => ['reference' => $reference, 'status' => $status, 'supplier_reference' => 'SUP-1']]);

    return test()->call('POST', '/api/webhooks/suppliers/mock', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_SIGNATURE' => hash_hmac('sha512', $body, 'supplier-secret'),
    ], content: $body);
}

it('completes a purchase spending bonus before cash', function () {
    $user = customer(bonus: 50_000, cash: 100_000);

    buy($user)
        ->assertCreated()
        ->assertJsonPath('data.status', 'success')
        ->assertJsonPath('data.bonus_amount', 50_000)
        ->assertJsonPath('data.cash_amount', 30_000);

    expect(balances($user))->toBe(['bonus_balance' => 0, 'cash_balance' => 70_000]);
});

it('rejects a purchase the wallet cannot cover without deducting anything', function () {
    $user = customer(bonus: 10_000, cash: 10_000);

    buy($user)->assertUnprocessable()->assertJsonPath('message', 'Insufficient wallet balance.');

    expect(balances($user))->toBe(['bonus_balance' => 10_000, 'cash_balance' => 10_000])
        ->and(Purchase::count())->toBe(0);
});

it('validates the product, the amount range and the idempotency key', function () {
    $user = customer();

    buy($user, ['product_code' => 'unknown'])->assertUnprocessable()->assertJsonValidationErrors('product_code', 'data');
    buy($user, ['product_code' => 'data-mtn-1gb', 'amount' => 90_000])->assertUnprocessable()->assertJsonValidationErrors('amount', 'data');
    buy($user, ['amount' => -5])->assertUnprocessable()->assertJsonValidationErrors('amount', 'data');
    buy($user, key: null)->assertUnprocessable()->assertJsonValidationErrors('idempotency_key', 'data');

    expect(Purchase::count())->toBe(0);
});

it('processes a repeated request with the same idempotency key only once', function () {
    $user = customer();

    $first = buy($user)->assertCreated()->json('data.reference');
    $second = buy($user)->assertCreated()->json('data.reference');

    expect($second)->toBe($first)
        ->and(Purchase::count())->toBe(1)
        ->and(balances($user))->toBe(['bonus_balance' => 0, 'cash_balance' => 70_000]);
});

it('refunds the exact amounts to their original balances when the supplier fails', function () {
    $user = customer(bonus: 50_000, cash: 100_000);

    buy($user, ['recipient' => FAIL_NUMBER])
        ->assertUnprocessable()
        ->assertJsonPath('data.status', 'failed');

    $purchase = Purchase::sole();

    expect(balances($user))->toBe(['bonus_balance' => 50_000, 'cash_balance' => 100_000])
        ->and($purchase->transactions()->where('type', TransactionType::PurchaseRefund)->pluck('amount', 'balance_type')->all())
        ->toBe(['bonus' => 50_000, 'cash' => 30_000]);
});

it('keeps a timed-out purchase pending without refunding, then settles it on requery', function () {
    $user = customer();

    buy($user, ['recipient' => TIMEOUT_NUMBER])
        ->assertAccepted()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.reason', 'supplier_timeout');

    expect(balances($user))->toBe(['bonus_balance' => 0, 'cash_balance' => 70_000]);

    $this->travel(3)->minutes();
    $this->artisan('purchases:requery')->assertSuccessful();

    expect(Purchase::sole()->status)->toBe(TransactionStatus::Success)
        ->and(balances($user))->toBe(['bonus_balance' => 0, 'cash_balance' => 70_000]);
});

it('settles a pending purchase from the supplier webhook and refunds a failure only once', function () {
    $user = customer();
    $reference = buy($user, ['recipient' => PENDING_NUMBER])->assertAccepted()->json('data.reference');

    sendSupplierWebhook($reference, 'failed')->assertOk();
    sendSupplierWebhook($reference, 'failed')->assertOk();

    expect(Purchase::sole()->status)->toBe(TransactionStatus::Failed)
        ->and(balances($user))->toBe(['bonus_balance' => 50_000, 'cash_balance' => 100_000])
        ->and(Purchase::sole()->transactions()->where('type', TransactionType::PurchaseRefund)->count())->toBe(2);
});

it('ignores a late supplier update for a purchase that is already final', function () {
    $user = customer();
    $reference = buy($user, ['recipient' => PENDING_NUMBER])->json('data.reference');

    sendSupplierWebhook($reference, 'success')->assertOk();
    sendSupplierWebhook($reference, 'failed')->assertOk();

    expect(Purchase::sole()->status)->toBe(TransactionStatus::Success)
        ->and(balances($user))->toBe(['bonus_balance' => 0, 'cash_balance' => 70_000]);
});

it('rejects supplier webhooks with a bad signature or unknown supplier', function () {
    $body = json_encode(['data' => ['reference' => 'x', 'status' => 'failed']]);

    $this->call('POST', '/api/webhooks/suppliers/mock', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SIGNATURE' => 'forged'], content: $body)
        ->assertUnauthorized();
    $this->call('POST', '/api/webhooks/suppliers/acme', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: $body)
        ->assertNotFound();
});

it('requires authentication', function () {
    $this->postJson('/api/purchases', [], ['Idempotency-Key' => 'k'])->assertUnauthorized();
});

it('applies the status the supplier confirms, not the status in the webhook', function () {
    $user = customer();
    $reference = buy($user, ['recipient' => PENDING_NUMBER])->json('data.reference');

    app()->instance(MockSupplier::class, new class(new MockSupplier) implements SupplierProviderI
    {
        public function __construct(private MockSupplier $mock) {}

        public function products(): array
        {
            return $this->mock->products();
        }

        public function purchase(Purchase $purchase): ProviderResult
        {
            return $this->mock->purchase($purchase);
        }

        public function requery(Purchase $purchase): ProviderResult
        {
            return $this->mock->requery($purchase);
        }

        public function verifyWebhook(Request $request): bool
        {
            return $this->mock->verifyWebhook($request);
        }

        public function parseWebhook(Request $request): SupplierWebhookData
        {
            return $this->mock->parseWebhook($request);
        }

        public function verifyTransaction(SupplierWebhookData $data): SupplierWebhookData
        {
            return new SupplierWebhookData($data->supplier, $data->purchaseReference, new ProviderResult(TransactionStatus::Failed, message: 'Confirmed failed'));
        }
    });

    sendSupplierWebhook($reference, 'success')->assertOk();

    expect(Purchase::sole()->status)->toBe(TransactionStatus::Failed)
        ->and(balances($user))->toBe(['bonus_balance' => 50_000, 'cash_balance' => 100_000]);
});
