<?php

/**
 * The rule is wired on BOTH requestable and archived. Whichever side
 * is being toggled fires the conflict. Verify every corner of the
 * truth table rather than trusting prohibited_if-shaped semantics,
 * which treat `0` as "present and not empty" and mis-fire on
 * single-flag changes.
 */

namespace Tests\Unit\Rules;

use App\Rules\RequestableArchivedMutex;
use Illuminate\Support\Facades\Validator;

function validateRequestableArchived(array $data): array
{
    $v = Validator::make($data, [
        'requestable' => ['nullable', 'boolean', new RequestableArchivedMutex],
        'archived' => ['nullable', 'boolean', new RequestableArchivedMutex],
    ]);

    return $v->errors()->toArray();
}

test('both truthy fires on both fields', function () {
    $errors = validateRequestableArchived(['requestable' => 1, 'archived' => 1]);

    expect($errors)->toHaveKey('requestable');
    expect($errors)->toHaveKey('archived');
    expect($errors['requestable'][0])->toBe(trans('general.requestable_archived_conflict'));
});

test('only requestable truthy passes', function () {
    expect(validateRequestableArchived(['requestable' => 1, 'archived' => 0]))->toBeEmpty();
});

test('only archived truthy passes', function () {
    expect(validateRequestableArchived(['requestable' => 0, 'archived' => 1]))->toBeEmpty();
});

test('both falsy passes', function () {
    expect(validateRequestableArchived(['requestable' => 0, 'archived' => 0]))->toBeEmpty();
});

test('missing sibling passes', function () {
    expect(validateRequestableArchived(['archived' => 1]))->toBeEmpty();
    expect(validateRequestableArchived(['requestable' => 1]))->toBeEmpty();
});
