<?php

use App\Enums\TransactionStatus;

it('only allows pending to move to a final status', function () {
    expect(TransactionStatus::Pending->transitions())->toBe([TransactionStatus::Success, TransactionStatus::Failed])
        ->and(TransactionStatus::Success->isFinal())->toBeTrue()
        ->and(TransactionStatus::Failed->isFinal())->toBeTrue()
        ->and(TransactionStatus::Failed->canTransitionTo(TransactionStatus::Success))->toBeFalse();
});

it('derives the statuses that may move into a target', function () {
    expect(TransactionStatus::sourcesFor(TransactionStatus::Failed))->toBe([TransactionStatus::Pending])
        ->and(TransactionStatus::sourcesFor(TransactionStatus::Pending))->toBe([]);
});
