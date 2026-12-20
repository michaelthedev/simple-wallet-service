<?php

use App\DTO\DepositWebhookData;
use App\Interfaces\Providers\PaymentProviderI;
use App\Jobs\ProcessDepositWebhook;
use App\Models\Deposit;
use App\Models\User;
use App\Services\Providers\MockPaymentProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    config([
        'demo.mock_payment.webhook_secret' => 'test-secret',
        'demo.deposit_bonus' => ['min_deposit' => 500_000, 'amount' => 10_000],
    ]);
});

function sendPaymentWebhook(array $data, ?string $signature = null, string $provider = 'mock'): TestResponse
{
    $body = json_encode(['event' => 'charge.completed', 'data' => $data]);

    return test()->call('POST', "/api/webhooks/payments/{$provider}", server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_SIGNATURE' => $signature ?? hash_hmac('sha512', $body, 'test-secret'),
    ], content: $body);
}

function paymentData(string $email, int $amount, string $status = 'success', string $reference = 'PAY-1'): array
{
    return ['reference' => $reference, 'amount' => $amount, 'status' => $status, 'customer' => ['email' => $email]];
}

it('acknowledges a verified notification and processes it on the queue', function () {
    Queue::fake();
    $user = User::factory()->create();

    sendPaymentWebhook(paymentData($user->email, 200_000))
        ->assertOk()
        ->assertJsonPath('message', 'Notification received.');

    Queue::assertPushed(ProcessDepositWebhook::class, fn ($job) => $job->data->providerReference === 'PAY-1'
        && $job->data->provider === 'mock');
    expect(Deposit::count())->toBe(0);
});

it('credits the cash balance and records the deposit in history', function () {
    $user = User::factory()->create();

    sendPaymentWebhook(paymentData($user->email, 200_000))->assertOk();

    $wallet = $user->wallet->fresh();
    $entry = $wallet->transactions()->sole();

    expect($wallet->cash_balance)->toBe(200_000)
        ->and($wallet->bonus_balance)->toBe(0)
        ->and($entry->type->value)->toBe('deposit')
        ->and($entry->deposit_id)->toBe(Deposit::sole()->id)
        ->and(Deposit::sole()->provider)->toBe('mock');
});

it('credits a payment only once no matter how often it is notified', function () {
    $user = User::factory()->create();

    sendPaymentWebhook(paymentData($user->email, 600_000))->assertOk();
    sendPaymentWebhook(paymentData($user->email, 600_000))->assertOk();

    expect(Deposit::count())->toBe(1)
        ->and($user->wallet->fresh()->cash_balance)->toBe(600_000)
        ->and($user->wallet->fresh()->bonus_balance)->toBe(10_000)
        ->and($user->wallet->transactions()->count())->toBe(2);
});

it('awards the deposit bonus only from the minimum deposit', function (int $amount, int $bonus) {
    $user = User::factory()->create();

    sendPaymentWebhook(paymentData($user->email, $amount))->assertOk();

    expect($user->wallet->fresh()->bonus_balance)->toBe($bonus);
})->with([
    'below minimum' => [499_999, 0],
    'at minimum' => [500_000, 10_000],
]);

it('rejects notifications with an invalid signature or unknown provider', function () {
    $user = User::factory()->create();

    sendPaymentWebhook(paymentData($user->email, 200_000), signature: 'forged')->assertUnauthorized();
    sendPaymentWebhook(paymentData($user->email, 200_000), provider: 'acme')->assertNotFound();

    expect(Deposit::count())->toBe(0)->and($user->wallet->fresh()->cash_balance)->toBe(0);
});

it('ignores payments that were not successful', function () {
    $user = User::factory()->create();

    sendPaymentWebhook(paymentData($user->email, 200_000, status: 'failed'))
        ->assertOk()
        ->assertJsonPath('message', 'Notification ignored: payment not successful.');

    expect(Deposit::count())->toBe(0);
});

it('rejects malformed notifications', function () {
    $user = User::factory()->create();

    sendPaymentWebhook(paymentData($user->email, -500))->assertUnprocessable();

    expect(Deposit::count())->toBe(0);
});

it('logs notifications for unknown customers without crediting anyone', function () {
    Log::spy();

    sendPaymentWebhook(paymentData('nobody@example.com', 200_000))->assertOk();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message) => $message === 'Deposit webhook for unknown customer');
    expect(Deposit::count())->toBe(0);
});

function providerConfirms(int $amount, bool $successful): void
{
    app()->instance(MockPaymentProvider::class, new class(new MockPaymentProvider, $amount, $successful) implements PaymentProviderI
    {
        public function __construct(private MockPaymentProvider $mock, private int $amount, private bool $successful) {}

        public function verifyWebhook(Request $request): bool
        {
            return $this->mock->verifyWebhook($request);
        }

        public function parseWebhook(Request $request): DepositWebhookData
        {
            return $this->mock->parseWebhook($request);
        }

        public function verifyTransaction(DepositWebhookData $data): DepositWebhookData
        {
            return new DepositWebhookData($data->provider, $data->providerReference, $data->customerEmail, $this->amount, $this->successful, $data->payload);
        }
    });
}

it('credits the amount the provider confirms, not the amount in the webhook', function () {
    $user = User::factory()->create();
    providerConfirms(amount: 150_000, successful: true);

    sendPaymentWebhook(paymentData($user->email, 900_000))->assertOk();

    expect($user->wallet->fresh()->cash_balance)->toBe(150_000)
        ->and(Deposit::sole()->amount)->toBe(150_000);
});

it('credits nothing when the provider does not confirm the payment', function () {
    $user = User::factory()->create();
    providerConfirms(amount: 900_000, successful: false);

    sendPaymentWebhook(paymentData($user->email, 900_000))->assertOk();

    expect(Deposit::count())->toBe(0)->and($user->wallet->fresh()->cash_balance)->toBe(0);
});
