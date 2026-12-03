<?php

namespace Tests\Unit\Support;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Tests\TestCase as ApplicationTestCase;

class UploadCleanupTest extends TestCase
{
    #[DataProvider('snapshotStates')]
    public function test_cleanup_preserves_existing_uploads_when_setup_fails(bool $capturedSnapshot): void
    {
        $directory = sys_get_temp_dir().'/snipe-upload-cleanup-'.bin2hex(random_bytes(8));
        mkdir($directory.'/public/uploads', 0700, true);
        mkdir($directory.'/private', 0700);
        $existing = [$directory.'/public/uploads/existing.txt', $directory.'/private/existing.txt'];
        foreach ($existing as $path) {
            file_put_contents($path, 'existing upload');
        }
        $created = $directory.'/public/uploads/created-by-test.txt';
        file_put_contents($created, 'new upload');
        $previousContainer = Container::getInstance();
        $previousToken = getenv('TEST_TOKEN');
        $previousEnvToken = $_ENV['TEST_TOKEN'] ?? null;
        $previousServerToken = $_SERVER['TEST_TOKEN'] ?? null;
        unset($_ENV['TEST_TOKEN'], $_SERVER['TEST_TOKEN']);
        putenv('TEST_TOKEN');

        try {
            $app = new Application($directory);
            $app->usePublicPath($directory.'/public');
            $app->instance('config', new Repository(['app' => ['private_uploads' => $directory.'/private']]));
            $case = new UploadCleanupHarness('runCleanup');
            if ($capturedSnapshot) {
                (new ReflectionProperty(ApplicationTestCase::class, 'uploadTreeSnapshot'))->setValue($case, $existing);
            }

            $case->runCleanup();

            foreach ($existing as $path) {
                $this->assertFileExists($path);
                $this->assertSame('existing upload', file_get_contents($path));
            }
            $this->assertSame(! $capturedSnapshot, file_exists($created));
        } finally {
            Container::setInstance($previousContainer);
            putenv($previousToken === false ? 'TEST_TOKEN' : 'TEST_TOKEN='.$previousToken);
            if ($previousEnvToken !== null) {
                $_ENV['TEST_TOKEN'] = $previousEnvToken;
            }
            if ($previousServerToken !== null) {
                $_SERVER['TEST_TOKEN'] = $previousServerToken;
            }
            foreach (array_merge($existing, [$created]) as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($directory.'/public/uploads');
            rmdir($directory.'/public');
            rmdir($directory.'/private');
            rmdir($directory);
        }
    }

    /** @return array<string, array{bool}> */
    public static function snapshotStates(): array
    {
        return ['setup failed before snapshot' => [false], 'setup captured a baseline' => [true]];
    }
}

/** Exercise cleanup against temporary upload roots without booting a database-backed test. */
class UploadCleanupHarness extends ApplicationTestCase
{
    public function runCleanup(): void
    {
        parent::tearDown();
    }
}
