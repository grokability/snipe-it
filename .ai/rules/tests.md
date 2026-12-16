---
paths:
  - 'tests/**'
---

# Tests

## Test environment uses array drivers

Feature tests hit the database. The test environment uses `array` drivers for cache, session, and mail.

## Database refresh comes from the base TestCase
`Tests\TestCase` already applies `LazilyRefreshDatabase` and seeds settings via `InitializesSettings`. Do not add `RefreshDatabase`, `DatabaseTransactions`, or `DatabaseMigrations` to an individual test.

## Test methods are snake_case
In class-based PHPUnit tests, name test methods in snake_case: `test_page_renders()`, `test_requires_permission()`. Never camelCase. Pest files name tests with a description instead (see "Pest test files").

## UI GET routes need a render and a permission test

Every UI GET route should have both a `test_page_renders` test and a `test_requires_permission` test.

## Authenticate API tests with actingAsForApi()
Use `$this->actingAsForApi($user)` in API tests and `$this->actingAs($user)` in UI tests.

## Feature and unit test placement
Feature tests live in `tests/Feature/`, grouped by the feature or resource under test. A resource with both API and web controllers splits its tests into `Api/` and `Ui/` subfolders matching the layer under test; cross-cutting feature-area suites stay flat in their folder. Unit tests live in `tests/Unit/`, grouped by the type under test (`Models/`, `Presenters/`, `Transformers/`...).

## Avoid calling truncate() in tests — use delete() or forceDelete()

Avoid using `Model::truncate()` or `DB::table(...)->truncate()` in a test. Use `Model::query()->delete()` (soft delete)
or `Model::query()->forceDelete()` (hard delete) instead — both are DML and roll back normally.

Why: TRUNCATE is DDL, and MySQL implicitly commits on DDL. That destroys the transaction `LazilyRefreshDatabase` wraps
each test in. Laravel spots the dead transaction at teardown, clears `RefreshDatabaseState::$migrated`, and re-runs
all migrations before the next test — roughly 10s per occurrence on MySQL. SQLite hides the problem entirely
because its DDL is transactional, so this only shows up on a MySQL run.

The same trap applies to any runtime DDL, notably `Schema::table()` — which is why creating a `CustomField` (its
`created` hook does `ALTER TABLE assets`) is expensive on MySQL.

Tell: the test that runs the DDL looks fast; the *next* test pays. A test suddenly reporting ~1,690 queries is paying
for a re-migration.

## Tests that only work on one database driver

CI runs the suite on SQLite, MySQL and Postgres. When a test can't work on one of them, call the matching helper from `Tests\Support\CanSkipTests` (already on `Tests\TestCase`) as the first line of the test:

- `$this->markIncompleteIfSqlite('…')` when it needs something SQLite lacks, such as `FOR UPDATE` locks.
- `$this->markIncompleteIfMySQL('…')` when it can't run on MySQL, such as DDL that breaks the test transaction.

Always pass a message that says why: `'SQLite grammar drops FOR UPDATE on compile, cannot observe the lock in the query log.'`, not `'This test is not compatible with SQLite'`. Don't check `config('database.default')` by hand: it holds the connection's name, not its driver. Use a helper only for a real driver limit, never to silence a failure you haven't explained.

## Pest test files

These rules describe a test file converted from a PHPUnit class to Pest. Class-based files that haven't been converted keep the rules above.

### File layout
In this order:
1. `<?php`
2. The file's docblock, if it has one, directly above `namespace` with one blank line between them. This is where a former class docblock goes, and any `//` or `/* */` comment that sat above the class.
3. `namespace` matching the directory (`Tests\Unit\Actions\Permissions`). Never leave it out, and never invent a namespace that differs from the directory.
4. `use` imports.
5. `pest()->group('x');` if the original class had `#[Group('x')]`, then `uses(Trait::class);` on its own line.
6. File-level `const` and functions.
7. `beforeEach`.
8. The tests.

### Tests
- Write `test('…', function () { … })`. The description is the old method name as lowercase words, with the `test_` prefix dropped: `test_it_decodes_valid_json_objects` becomes `test('it decodes valid json objects', …)`. Don't reword descriptions during a conversion.
- Don't add `uses(TestCase::class)` or `extends`. `tests/Pest.php` binds `Tests\TestCase` and the `feature`/`unit`/`api`/`ui` groups by directory. Add `->group()` to a test only when its file mixes API and UI tests.
- A test file declares no named classes. Pest runs the last `TestCase` subclass declared in a file, so a second one silently skips every test in it. Put fixture classes in their own file under `tests/Support`.

### Assertions
- Use `expect()`. Convert any `$this->assert…` that drift leaves behind.
- Put the value the code produced in `expect()` and the expected value in the matcher. When the original equality assertion had its arguments reversed (`assertEquals($field->format, 'IP')`), swap them: `expect($field->format)->toEqual('IP')`.
- Keep `$this->assert…` only when there is an explicit reason:
  - no Pest matcher exists, as with Laravel and `TestCase` assertions (`assertDatabaseHas`, `assertHasTheseActionLogs`);
  - an `assertContains`/`assertNotContains`(`Equals`) call carries a message, since `toContain` takes none;
  - an `assertStringContainsString`/`assertStringNotContainsString` call carries a message, for the same reason;
  - a negated assertion (`assertNotSame`, `assertNotEmpty`) carries a message. After `->not`, Pest truncates the message and prints it as if it were an expected value.
- Carry assertion messages over: pass the matcher's `$message` argument, or `message:` for `toHaveKey`/`toHaveProperty`.
- Write `$this->expectException…` as `test()->expectException…` (it is protected, see "Constants and helpers"). Don't convert it to `->throws()`.

### Fixtures and state
- `setUp` becomes `beforeEach`. Put a fixture in `beforeEach` only if every test in the file needs it, and create the rest inside the tests that use them. A test that counts rows or checks an empty state changes meaning if it inherits a fixture.
- A class property with a default value is assigned that default in `beforeEach`.
- `tearDown` becomes `afterEach`, without the `parent::tearDown()` call.
- Never hold state in a file-level `$variable`. Tests don't capture it, and factories at file scope run before the app boots.
- No `/** @var */` docblocks on `beforeEach` assignments.
- Never name a `$this->` property after a `Tests\TestCase` property (`$settings`, or any of its private properties).
- Call a closure stored in a property with parentheses around it: `($this->render)(...)`.

### Constants and helpers
- A class constant becomes a file-level `const` with the same name.
- A helper only one file uses becomes a namespaced function. Its name must be unique within the directory: same-namespace functions fatal with "Cannot redeclare", and a duplicate `const` only warns and keeps the first value.
- A helper copied across several files moves into a trait in `tests/Support`. Pest files pull it in with `uses(Trait::class)`, and PHPUnit classes with `use Trait;`.
- A helper that needs the test case calls `test()->method()`.
  - Use `app()`, never `test()->app`.
  - Never change a property in place through `test()` (`test()->x[] = …`, `test()->x++`). Assign the whole value: `test()->x = [...test()->x, $v]`.
- Call PHPUnit's protected methods through `test()`, in tests and hooks as well as helpers: the mock matchers (`->expects(test()->once())`, `never()`, `exactly()`, `any()`, `atLeastOnce()`) and `test()->expectException…`. `$this->` works too, but PhpStorm flags it as protected access. Everything else stays on `$this` in tests and hooks, including Laravel's methods (`$this->assertDatabaseHas()`, `$this->actingAs()`).
- A data provider shared through a trait becomes a `dataset()` in `tests/Datasets/`.

### Datasets
- A data provider used by one test becomes an inline `->with([...])` on that test, keyed by the original case names. Don't declare a named `dataset()` for it.
- A data provider used by several tests in the same file becomes a named `dataset()` placed above the first test that uses it.
- Keep factory calls inside a closure per case, so they run after the app boots.
- The test takes each value as its own typed parameter: `function (Model $target, string $expectedLocationName)`, not one `$data` array it unpacks. Pest calls the case closure and passes the returned array's values **by position**; the keys are ignored. List the keys in the same order as the parameters. Keys stay snake_case, as array keys do elsewhere, even though the parameters are camelCase.
- A case closure that only returns an array is a short closure: `fn () => [...]`. A closure with statements before its `return` stays `function () { … }`.

### What gets dropped
- `Tests\Concerns` interfaces. A Pest file can't implement one.

### Comments
Every comment from the original file survives word for word, next to the same code. `tests/Support/PestConversion/comment-check.php` checks this. Exceptions:
- A comment that names a test method which is now a Pest test names the new description instead, in quotes: `test_auto_increment_big` becomes `'auto increment big'`.
- A data provider's `@return` docblock is dropped along with the provider method.
