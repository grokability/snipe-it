<?php

namespace Tests\Feature\Authentication;

use App\Services\Saml;
use Tests\TestCase;

class SamlSessionReloadTest extends TestCase
{
    public function test_saml_data_written_after_construction_is_picked_up_on_reload(): void
    {
        $this->settings->set(['saml_enabled' => 1]);

        $saml = app(Saml::class);
        $this->assertFalse($saml->isAuthenticated());

        session([Saml::DATA_SESSION_KEY => ['nameId' => 'ada@example.com', 'sessionIndex' => 'abc']]);

        $saml->loadDataFromSession();

        $this->assertTrue($saml->isAuthenticated());
        $this->assertSame('ada@example.com', $saml->getNameId());
        $this->assertSame('abc', $saml->getSessionIndex());
    }
}
