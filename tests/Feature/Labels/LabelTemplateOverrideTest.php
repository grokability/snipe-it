<?php

namespace Tests\Feature\Labels;

use App\Models\Asset;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An optional label template override:
 *   GET  /hardware/{id}/label?template=Tapes/Brother/TZe_24mm_A
 *   POST /api/v1/hardware/labels  {"asset_tags": [...], "template": "..."}
 *
 * Without an override (absent, empty, whitespace or non-string), the template
 * configured in Settings > Labels must be used, exactly as before.
 */
class LabelTemplateOverrideTest extends TestCase
{
    private const LETTER = [612.0, 792.0];       // DefaultLabel

    private const TZE_24MM_A = [184.252, 68.0315]; // 65mm x 24mm

    private int $outerObLevel = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outerObLevel = ob_get_level();
        $this->settings->set([
            'label2_enable' => 1,
            'label2_template' => 'DefaultLabel',
            'label2_2d_type' => 'QRCODE',
            'label2_2d_target' => 'hardware_id',
        ]);
    }

    protected function tearDown(): void
    {
        while (ob_get_level() > $this->outerObLevel) {
            ob_end_clean();
        }
        parent::tearDown();
    }

    /** Web route streams the PDF inline (TCPDF 'I'); capture it from the output buffer. */
    private function webLabel(Asset $asset, ?string $query = null): array
    {
        ob_start();
        $response = $this->actingAs(User::factory()->viewAssets()->create())
            ->get(route('label/hardware', $asset->id).($query ?? ''));
        $pdf = ob_get_clean();

        return [$response, $pdf];
    }

    private function pageSize(string $pdf): array
    {
        $this->assertStringStartsWith('%PDF', $pdf, 'Response is not a PDF');
        preg_match('/\/MediaBox\s*\[\s*([\d.]+)\s+([\d.]+)\s+([\d.]+)\s+([\d.]+)\s*\]/', $pdf, $m);

        return [round((float) $m[3], 3), round((float) $m[4], 3)];
    }

    private function assertPageSize(array $expected, string $pdf): void
    {
        [$w, $h] = $this->pageSize($pdf);
        $this->assertEqualsWithDelta($expected[0], $w, 0.01);
        $this->assertEqualsWithDelta($expected[1], $h, 0.01);
    }

    #[Test]
    public function web_label_without_template_uses_the_configured_default(): void
    {
        $asset = Asset::factory()->create();

        foreach (['', '?template=', '?template=%20%20', '?template[]=Tapes/Brother/TZe_24mm_A'] as $query) {
            [$response, $pdf] = $this->webLabel($asset, $query);
            $response->assertOk();
            $this->assertPageSize(self::LETTER, $pdf);
        }
    }

    #[Test]
    public function web_label_honours_template_override_in_any_separator_form(): void
    {
        $asset = Asset::factory()->create();

        foreach ([
            '?template=Tapes/Brother/TZe_24mm_A',
            '?template=Tapes%5CBrother%5CTZe_24mm_A',
            '?template=Tapes%2FBrother%2FTZe_24mm_A',
        ] as $query) {
            [$response, $pdf] = $this->webLabel($asset, $query);
            $response->assertOk();
            $this->assertPageSize(self::TZE_24MM_A, $pdf);
        }
    }

    #[Test]
    public function web_label_with_unknown_template_returns_404(): void
    {
        $asset = Asset::factory()->create();

        foreach (['?template=NoSuchTemplate', '?template=custom:999999', '?template=../../User'] as $query) {
            [$response] = $this->webLabel($asset, $query);
            $response->assertNotFound();
        }
    }

    #[Test]
    public function web_label_override_is_ignored_when_legacy_engine_is_enabled(): void
    {
        $this->settings->set(['label2_enable' => 0]);
        $asset = Asset::factory()->create();

        [$response, $output] = $this->webLabel($asset, '?template=NoSuchTemplate');
        $response->assertOk()->assertSee($asset->asset_tag);
        $this->assertStringNotContainsString('%PDF', $output.$response->getContent());
    }

    #[Test]
    public function api_labels_return_json_with_base64_pdf_using_default_template(): void
    {
        $asset = Asset::factory()->create();

        foreach ([[], ['template' => null], ['template' => '']] as $extra) {
            $response = $this->actingAsForApi(User::factory()->viewAssets()->create())
                ->postJson(route('api.assets.labels'), ['asset_tags' => [$asset->asset_tag]] + $extra)
                ->assertOk()
                ->assertJsonPath('status', 'success');

            $this->assertPageSize(self::LETTER, base64_decode($response->json('payload.pdf')));
        }
    }

    #[Test]
    public function api_labels_honour_template_override(): void
    {
        $asset = Asset::factory()->create();

        $response = $this->actingAsForApi(User::factory()->viewAssets()->create())
            ->postJson(route('api.assets.labels'), [
                'asset_tags' => [$asset->asset_tag],
                'template' => 'Tapes/Brother/TZe_24mm_A',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertPageSize(self::TZE_24MM_A, base64_decode($response->json('payload.pdf')));
    }

    #[Test]
    public function api_labels_with_unknown_template_return_404(): void
    {
        $asset = Asset::factory()->create();

        $this->actingAsForApi(User::factory()->viewAssets()->create())
            ->postJson(route('api.assets.labels'), [
                'asset_tags' => [$asset->asset_tag],
                'template' => 'NoSuchTemplate',
            ])
            ->assertNotFound()
            ->assertJsonPath('status', 'error');
    }
}
