<?php

namespace Tests\Feature\CalendarEvents;

use App\Models\AssetModel;
use App\Models\CheckoutRequest;
use App\Models\Company;
use App\Models\User;
use Tests\TestCase;

class CheckoutRequestAssetModelCrossTenantTest extends TestCase
{
    private function queryCalendar(User $viewer): array
    {
        return collect(
            $this->actingAsForApi($viewer)
                ->getJson(route('api.calendar.events', [
                    'start' => now()->subMonth()->toIso8601String(),
                    'end' => now()->addMonths(2)->toIso8601String(),
                    'event_type' => ['request.reservation'],
                    'limit' => 500,
                ]))
                ->assertOk()
                ->json('events')
        )->pluck('extendedProps.source_id')->all();
    }

    private function createAssetModelRequest(User $requester, AssetModel $model, array $overrides = []): CheckoutRequest
    {
        return CheckoutRequest::factory()->create(array_merge([
            'user_id' => $requester->id,
            'requestable_id' => $model->id,
            'requestable_type' => AssetModel::class,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDays(3),
        ], $overrides));
    }

    public function test_strict_fmcs_hides_cross_company_assetmodel_reservation_from_calendar(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $viewerInA = $companyA->users()->save(User::factory()->checkoutAssets()->make());
        $requesterInB = $companyB->users()->save(User::factory()->make());

        $sharedModel = AssetModel::factory()->create();
        $foreignRequest = $this->createAssetModelRequest($requesterInB, $sharedModel, [
            'notes' => 'VCIY-2026-0011-FOREIGN-NOTE',
        ]);

        $response = $this->actingAsForApi($viewerInA)
            ->getJson(route('api.calendar.events', [
                'start' => now()->subMonth()->toIso8601String(),
                'end' => now()->addMonths(2)->toIso8601String(),
                'event_type' => ['request.reservation'],
                'limit' => 500,
            ]))
            ->assertOk();

        $sourceIds = collect($response->json('events'))
            ->pluck('extendedProps.source_id')
            ->all();

        $this->assertNotContains(
            $foreignRequest->id,
            $sourceIds,
            'Company A viewer must not see Company B user\'s AssetModel reservation via calendar.',
        );
        $this->assertStringNotContainsString('VCIY-2026-0011-FOREIGN-NOTE', $response->getContent());
    }

    public function test_floater_mode_still_hides_cross_company_assetmodel_reservation_from_calendar(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->enableFloaterMode();

        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $viewerInA = $companyA->users()->save(User::factory()->checkoutAssets()->make());
        $requesterInB = $companyB->users()->save(User::factory()->make());

        $sharedModel = AssetModel::factory()->create();
        $foreignRequest = $this->createAssetModelRequest($requesterInB, $sharedModel);

        $sourceIds = $this->queryCalendar($viewerInA);

        $this->assertNotContains(
            $foreignRequest->id,
            $sourceIds,
            'Floater mode must not let a company-scoped viewer see other tenants\' AssetModel reservations.',
        );
    }

    public function test_strict_fmcs_empty_pivot_viewer_cannot_see_company_scoped_assetmodel_reservation(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $companyB = Company::factory()->create();
        $requesterInB = $companyB->users()->save(User::factory()->make());

        $sharedModel = AssetModel::factory()->create();
        $foreignRequest = $this->createAssetModelRequest($requesterInB, $sharedModel);

        $emptyPivotViewer = User::factory()->checkoutAssets()->create();

        $sourceIds = $this->queryCalendar($emptyPivotViewer);

        $this->assertNotContains(
            $foreignRequest->id,
            $sourceIds,
            'Empty-pivot viewer under strict FMCS must not see company-scoped AssetModel reservations.',
        );
    }

    public function test_floater_mode_same_company_assetmodel_reservation_still_visible_on_calendar(): void
    {
        // Positive control: under floater FMCS the CompanyableScope on
        // calendar_events admits null-company rows into the viewer's
        // set, so the fix must still let Company A's own reservation
        // through for a Company A viewer. Strict mode is not a
        // meaningful positive case because CheckoutRequest events are
        // written with calendar_events.company_id = NULL and the
        // strict scope filters all null rows out of a company-scoped
        // viewer's query before the policy even runs.
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->enableFloaterMode();

        $companyA = Company::factory()->create();

        $viewerInA = $companyA->users()->save(User::factory()->checkoutAssets()->make());
        $requesterInA = $companyA->users()->save(User::factory()->make());

        $sharedModel = AssetModel::factory()->create();
        $ownRequest = $this->createAssetModelRequest($requesterInA, $sharedModel);

        $sourceIds = $this->queryCalendar($viewerInA);

        $this->assertContains(
            $ownRequest->id,
            $sourceIds,
            'Same-company reservation must remain visible to the Company A viewer under floater FMCS.',
        );
    }
}
