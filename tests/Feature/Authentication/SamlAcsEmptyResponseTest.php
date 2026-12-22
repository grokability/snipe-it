<?php

namespace Tests\Feature\Authentication;

use App\Models\User;
use Tests\TestCase;

class SamlAcsEmptyResponseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // CheckForSetup middleware redirects to /setup when no users exist.
        User::factory()->create();
    }

    public function test_empty_saml_response_redirects_to_login_instead_of_500(): void
    {
        $this->post(route('saml.acs'), ['SAMLResponse' => ''])
            ->assertRedirect(route('login'));
    }

    public function test_missing_saml_response_redirects_to_login_instead_of_500(): void
    {
        $this->post(route('saml.acs'), [])
            ->assertRedirect(route('login'));
    }
}
