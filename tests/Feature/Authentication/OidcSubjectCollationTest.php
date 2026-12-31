<?php

namespace Tests\Feature\Authentication;

use App\Models\User;
use App\Services\Oidc\OidcTokenValidator;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

/**
 * Regression coverage for the OIDC subject-collation bypass fix.
 *
 * `OidcUserResolver::findByIssuerAndSubject` looked up `oidc_subject`
 * with a plain `WHERE =`. Under the default MySQL/MariaDB collation
 * `utf8mb4_unicode_ci` that comparison folds accents and case, so a
 * token with sub `admín` resolved to the user pinned to `admin`, and
 * a GitHub Actions token for branch `Main` resolved to the user
 * pinned to branch `main`. The fix re-checks both the issuer and
 * subject byte-for-byte in PHP after the query returns.
 *
 * Needs MySQL or MariaDB for the folding cases. SQLite does not fold
 * accents or case through its `=` operator, so the folding half of
 * the test can't run there.
 */
class OidcSubjectCollationTest extends TestCase
{
    private string $issuer = 'https://issuer.test/v2.0';

    private string $audience = 'api://snipe-test';

    private string $kid = 'test-key-1';

    private string $privatePem;

    protected function setUp(): void
    {
        parent::setUp();

        // Snipe redirects unauthenticated requests to the setup wizard
        // (302) until at least one user exists -- create one so we get
        // real 401s instead of setup redirects.
        User::factory()->create();

        $res = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $privatePem = '';
        openssl_pkey_export($res, $privatePem);
        $this->privatePem = $privatePem;
        $publicPem = openssl_pkey_get_details($res)['key'];

        config([
            'oidc.enabled' => true,
            'oidc.issuers' => [$this->issuer],
            'oidc.audiences' => [$this->audience],
            'oidc.algorithms' => ['RS256'],
            'oidc.username_claim' => 'preferred_username',
            'oidc.leeway' => 60,
        ]);

        $this->app->instance(OidcTokenValidator::class, new class($publicPem, $this->kid, $this->issuer) extends OidcTokenValidator
        {
            private string $pub;

            private string $signingKid;

            private string $expectedIssuer;

            public function __construct(string $pub, string $signingKid, string $expectedIssuer)
            {
                $this->pub = $pub;
                $this->signingKid = $signingKid;
                $this->expectedIssuer = $expectedIssuer;
            }

            protected function signingKeys(string $issuer): array
            {
                Assert::assertSame($this->expectedIssuer, $issuer);

                return [$this->signingKid => new Key($this->pub, 'RS256')];
            }
        });
    }

    private function token(array $overrides = []): string
    {
        $now = time();
        $payload = array_merge([
            'iss' => $this->issuer,
            'aud' => $this->audience,
            'sub' => 'subject-123',
            'preferred_username' => 'oidcuser',
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + 3600,
        ], $overrides);

        return JWT::encode($payload, $this->privatePem, 'RS256', $this->kid);
    }

    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }

    private function seedVictimPinnedTo(string $sub): void
    {
        User::factory()->superuser()->create([
            'username' => 'boss',
            'activated' => 1,
            'oidc_issuer' => $this->issuer,
            'oidc_subject' => $sub,
        ]);
    }

    public function test_accented_lookalike_of_a_pinned_subject_is_rejected(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('utf8mb4_unicode_ci collation folding does not apply under SQLite.');
        }

        $this->seedVictimPinnedTo('admin@example.test');

        $this->withHeaders($this->bearer($this->token(['sub' => 'admín@example.test'])))
            ->getJson('/api/v1/users/me')
            ->assertStatus(401);
    }

    public function test_case_differing_branch_subject_is_rejected(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('utf8mb4_unicode_ci collation folding does not apply under SQLite.');
        }

        $this->seedVictimPinnedTo('repo:acme/infra:ref:refs/heads/main');

        $this->withHeaders($this->bearer($this->token(['sub' => 'repo:acme/infra:ref:refs/heads/Main'])))
            ->getJson('/api/v1/users/me')
            ->assertStatus(401);
    }

    public function test_exact_matching_subject_still_resolves_to_the_pinned_user(): void
    {
        $this->seedVictimPinnedTo('admin@example.test');

        $this->withHeaders($this->bearer($this->token(['sub' => 'admin@example.test'])))
            ->getJson('/api/v1/users/me')
            ->assertOk()
            ->assertJsonPath('username', 'boss');
    }

    public function test_unrelated_subject_is_rejected_whether_or_not_collation_folds(): void
    {
        $this->seedVictimPinnedTo('admin@example.test');

        $this->withHeaders($this->bearer($this->token(['sub' => 'mallory@example.test'])))
            ->getJson('/api/v1/users/me')
            ->assertStatus(401);
    }
}
