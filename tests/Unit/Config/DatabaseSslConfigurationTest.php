<?php

/**
 * Coverage for the PDO SSL options block in config/database.php. Loads the
 * real config file under different env combinations rather than a hand-rolled
 * simulator, so the tests would actually catch a regression in the file
 * itself (which the earlier simulator-based version could not, see #19411).
 */

namespace Tests\Unit\Config;

use PDO;

/**
 * Every DB_SSL_* key this test manipulates. The snapshot/restore in
 * setUp and the reset in loadDatabaseConfig must cover the exact same
 * set: any key mutated but not restored would bake into the *next*
 * test's setUp config boot and break its mysql connection with "Cannot
 * connect to MySQL using SSL". A single source of truth keeps them in sync.
 */
const SSL_KEYS = [
    'DB_SSL',
    'DB_SSL_IS_PAAS',
    'DB_SSL_KEY_PATH',
    'DB_SSL_CERT_PATH',
    'DB_SSL_CA_PATH',
    'DB_SSL_CIPHER',
    'DB_SSL_VERIFY_SERVER',
    'DB_DUMP_SKIP_SSL',
    'DB_DUMP_SSL_FLAG',
    'DB_DUMP_SINGLE_TRANSACTION',
];

/**
 * Set the env vars this test needs, re-require the config file, and
 * return the fully-built connections array. Any env key not passed is
 * unset so it doesn't leak in from the surrounding test env.
 *
 * @param  array<string, string|null>  $env
 * @return array<string, mixed>
 */
function loadDatabaseConfig(array $env): array
{
    foreach (SSL_KEYS as $key) {
        unset($_ENV[$key], $_SERVER[$key]);
        putenv($key);
    }

    foreach ($env as $key => $value) {
        if ($value === null) {
            $_ENV[$key] = 'null';
            $_SERVER[$key] = 'null';
            putenv("$key=null");
        } else {
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
            putenv("$key=$value");
        }
    }

    return require base_path('config/database.php');
}

/**
 * Record every SSL env key as it stands before this test mutates it.
 */
function snapshotSslEnv(): void
{
    $originalSslEnv = [];

    foreach (SSL_KEYS as $key) {
        $originalSslEnv[$key] = [
            'env' => $_ENV[$key] ?? false,
            'server' => $_SERVER[$key] ?? false,
            'getenv' => getenv($key),
        ];
    }

    test()->originalSslEnv = $originalSslEnv;
}

/**
 * Put every SSL env key back exactly as it was before this test ran, so
 * a mutated value can't bake into the next test's config boot.
 */
function restoreSslEnv(): void
{
    foreach (test()->originalSslEnv as $key => $original) {
        unset($_ENV[$key], $_SERVER[$key]);
        putenv($key);

        if ($original['env'] !== false) {
            $_ENV[$key] = $original['env'];
        }
        if ($original['server'] !== false) {
            $_SERVER[$key] = $original['server'];
        }
        if ($original['getenv'] !== false) {
            putenv("$key={$original['getenv']}");
        }
    }
}

beforeEach(function () {
    snapshotSslEnv();

    $this->beforeApplicationDestroyed(fn () => restoreSslEnv());
});

test('ssl disabled yields no pdo options', function () {
    $config = loadDatabaseConfig(['DB_SSL' => 'false']);

    expect($config['connections']['mysql']['options'])->toBe([]);
    expect($config['connections']['mariadb']['options'])->toBe([]);
});

test('ssl enabled paas mode includes ca and verify only', function () {
    $config = loadDatabaseConfig([
        'DB_SSL' => 'true',
        'DB_SSL_IS_PAAS' => 'true',
        'DB_SSL_CA_PATH' => '/path/to/ca.pem',
        'DB_SSL_VERIFY_SERVER' => 'true',
    ]);

    $options = $config['connections']['mysql']['options'];

    expect($options[PDO::MYSQL_ATTR_SSL_CA])->toBe('/path/to/ca.pem');
    expect($options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT])->toBeTrue();
    expect($options)->not->toHaveKey(PDO::MYSQL_ATTR_SSL_KEY);
    expect($options)->not->toHaveKey(PDO::MYSQL_ATTR_SSL_CERT);
    expect($options)->not->toHaveKey(PDO::MYSQL_ATTR_SSL_CIPHER);
});

test('ssl enabled self hosted mode includes full client cert set', function () {
    $config = loadDatabaseConfig([
        'DB_SSL' => 'true',
        'DB_SSL_KEY_PATH' => '/path/to/key.pem',
        'DB_SSL_CERT_PATH' => '/path/to/cert.pem',
        'DB_SSL_CA_PATH' => '/path/to/ca.pem',
        'DB_SSL_CIPHER' => 'ECDHE-RSA-AES256-GCM-SHA384',
    ]);

    $options = $config['connections']['mysql']['options'];

    expect($options[PDO::MYSQL_ATTR_SSL_KEY])->toBe('/path/to/key.pem');
    expect($options[PDO::MYSQL_ATTR_SSL_CERT])->toBe('/path/to/cert.pem');
    expect($options[PDO::MYSQL_ATTR_SSL_CA])->toBe('/path/to/ca.pem');
    expect($options[PDO::MYSQL_ATTR_SSL_CIPHER])->toBe('ECDHE-RSA-AES256-GCM-SHA384');
});

test('null cipher is omitted not passed as null', function () {
    // Regression for #19411. .env.example ships DB_SSL_CIPHER=null and
    // the old code passed that through as PDO::MYSQL_ATTR_SSL_CIPHER =>
    // null, which made libmysql / libmariadb fail with "Cannot connect
    // to MySQL using SSL". A null cipher MUST be omitted so the driver
    // negotiates a default.
    $config = loadDatabaseConfig([
        'DB_SSL' => 'true',
        'DB_SSL_KEY_PATH' => '/path/to/key.pem',
        'DB_SSL_CERT_PATH' => '/path/to/cert.pem',
        'DB_SSL_CA_PATH' => '/path/to/ca.pem',
        'DB_SSL_CIPHER' => null,
    ]);

    $options = $config['connections']['mysql']['options'];

    expect($options)->not->toHaveKey(PDO::MYSQL_ATTR_SSL_CIPHER);
});

test('null paths are omitted across every ssl key', function () {
    // Same shape trap as CIPHER: any of the path envs left at the
    // .env.example default of `null` would land as PDO::MYSQL_ATTR_SSL_*
    // => null and break the SSL handshake. Every path key gets the
    // omit-when-null treatment.
    $config = loadDatabaseConfig([
        'DB_SSL' => 'true',
        'DB_SSL_KEY_PATH' => null,
        'DB_SSL_CERT_PATH' => null,
        'DB_SSL_CA_PATH' => null,
        'DB_SSL_CIPHER' => null,
    ]);

    $options = $config['connections']['mysql']['options'];

    expect($options)->not->toHaveKey(PDO::MYSQL_ATTR_SSL_KEY);
    expect($options)->not->toHaveKey(PDO::MYSQL_ATTR_SSL_CERT);
    expect($options)->not->toHaveKey(PDO::MYSQL_ATTR_SSL_CA);
    expect($options)->not->toHaveKey(PDO::MYSQL_ATTR_SSL_CIPHER);

    // VERIFY_SERVER_CERT is always included with a bool cast because
    // both true and false are valid values.
    expect($options)->toHaveKey(PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT);
    expect($options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT])->toBeFalse();
});

test('mariadb connection shares the same ssl options', function () {
    $config = loadDatabaseConfig([
        'DB_SSL' => 'true',
        'DB_SSL_KEY_PATH' => '/path/to/key.pem',
        'DB_SSL_CERT_PATH' => '/path/to/cert.pem',
        'DB_SSL_CA_PATH' => '/path/to/ca.pem',
    ]);

    expect($config['connections']['mariadb']['options'])->toBe($config['connections']['mysql']['options']);
});

test('dump skip ssl true adds skip ssl to dump options', function () {
    // Regression for #20117. env() returns a boolean for `true`, so the
    // old `=== 'true'` check never matched and the flag did nothing.
    $config = loadDatabaseConfig(['DB_DUMP_SKIP_SSL' => 'true']);

    expect($config['connections']['mysql']['dump']['skip_ssl'])->toBeTrue();
    expect($config['connections']['mariadb']['dump']['skip_ssl'])->toBeTrue();
});

test('dump skip ssl unset or false leaves skip ssl out', function () {
    $config = loadDatabaseConfig([]);
    expect($config['connections']['mysql']['dump'])->not->toHaveKey('skip_ssl');

    $config = loadDatabaseConfig(['DB_DUMP_SKIP_SSL' => 'false']);
    expect($config['connections']['mysql']['dump'])->not->toHaveKey('skip_ssl');
});

test('dump ssl flag overrides the server version guess', function () {
    // Regression for #20155. mariadb-dump rejects the ssl-mode=DISABLED that
    // spatie picks for a MySQL 8.4+ server.
    $config = loadDatabaseConfig(['DB_DUMP_SKIP_SSL' => 'true', 'DB_DUMP_SSL_FLAG' => 'skip-ssl']);
    expect($config['connections']['mysql']['dump']['ssl_flag'])->toBe('skip-ssl');

    $config = loadDatabaseConfig(['DB_DUMP_SKIP_SSL' => 'true']);
    expect($config['connections']['mysql']['dump'])->not->toHaveKey('ssl_flag');
});

test('dump single transaction true adds it to dump options', function () {
    $config = loadDatabaseConfig(['DB_DUMP_SINGLE_TRANSACTION' => 'true']);

    expect($config['connections']['mysql']['dump']['use_single_transaction'])->toBeTrue();
    expect($config['connections']['mariadb']['dump']['use_single_transaction'])->toBeTrue();
});

test('dump single transaction unset or false leaves it out', function () {
    // A `false` value would reach spatie's callMethodOnDumper, which calls
    // useSingleTransaction() with no args and enables it (see #19120).
    $config = loadDatabaseConfig([]);
    expect($config['connections']['mysql']['dump'])->not->toHaveKey('use_single_transaction');

    $config = loadDatabaseConfig(['DB_DUMP_SINGLE_TRANSACTION' => 'false']);
    expect($config['connections']['mysql']['dump'])->not->toHaveKey('use_single_transaction');
});
