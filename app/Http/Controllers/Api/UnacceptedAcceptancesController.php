<?php

namespace App\Http\Controllers\Api;

use App\Console\Commands\SendAcceptanceReminder;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\SendAcceptanceRemindersRequest;
use App\Http\Transformers\AcceptancesTransformer;
use App\Models\CheckoutAcceptance;
use App\Notifications\UnacceptedAssetReminderNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * JSON endpoint powering /unaccepted-acceptances (via
 * UnacceptedAcceptancesController's Blade view).
 *
 * Query scoping, morph eager-loading, and the per-row FMCS filter
 * live on CheckoutAcceptanceQueryBuilder::visibleToCurrentUser so
 * the controller stays thin and the scoping decisions have one home.
 */
class UnacceptedAcceptancesController extends Controller
{
    public function index(Request $request): array
    {
        $this->authorize('canCheckoutAtLeastOneItemType');

        $query = CheckoutAcceptance::pending()->visibleToCurrentUser();

        if ($request->boolean('deleted')) {
            $query->onlyTrashed();
        }

        if ($request->filled('filter') || $request->filled('search')) {
            $query->TextSearch($request->input('filter') ?: $request->input('search'));
        }

        $total = (clone $query)->count();
        $offset = ($request->input('offset') > $total) ? $total : app('api_offset_value');
        $limit = app('api_limit_value');
        $order = ($request->input('order') == 'asc') ? 'asc' : 'desc';

        switch ($request->input('sort')) {
            case 'days_pending':
                $query->orderBy('checkout_acceptances.created_at', $order === 'asc' ? 'desc' : 'asc');
                break;
            case 'deleted_at':
                $query->orderBy('checkout_acceptances.deleted_at', $order);
                break;
            case 'item.name':
                $query->orderByItemName($order);
                break;
            case 'asset_tag':
                $query->orderByAssetTag($order);
                break;
            case 'company.name':
                $query->orderByItemCompany($order);
                break;
            case 'category.name':
                $query->orderByItemCategory($order);
                break;
            case 'model.name':
                $query->orderByItemModel($order);
                break;
            case 'target.name':
                $query->orderByTargetName($order);
                break;
            default:
                $query->orderBy('checkout_acceptances.created_at', $order);
                break;
        }

        $page = $query->skip($offset)->take($limit)->get();

        return (new AcceptancesTransformer)->transformAcceptances($page, $total);
    }

    /**
     * Send reminder emails to users with unaccepted items. No `ids`
     * supplied: delegates to snipeit:acceptance-reminder so the
     * send-all shape is identical to the console command. With ids:
     * routes through UnacceptedAssetReminderNotification::dispatchForAcceptanceIds
     * which dedupes by assignee and surfaces a skip tally.
     */
    public function sendReminders(SendAcceptanceRemindersRequest $request): JsonResponse
    {
        $ids = array_values(array_unique(array_map(intval(...), $request->validated('ids') ?? [])));

        if ($ids === []) {
            // The install-wide dispatch is an admin operation. Baseline
            // checkout permission is enough for id-scoped reminders but
            // not for sending to every pending acceptance in the system.
            if (! auth()->user()?->isSuperUser()) {
                return response()->json(
                    Helper::formatStandardApiResponse('error', null, trans('general.insufficient_permissions')),
                    403,
                );
            }

            $result = SendAcceptanceReminder::dispatchAll();

            return response()->json(
                Helper::formatStandardApiResponse(
                    'success',
                    [
                        'mode' => 'all',
                        'sent' => $result['sent'],
                        'skipped' => [
                            'failed' => $result['failed'],
                            'no_email' => count($result['no_email']),
                        ],
                    ],
                    trans_choice('admin/reports/general.reminder_sent_count', $result['sent'], ['count' => $result['sent']]),
                ),
            );
        }

        $result = UnacceptedAssetReminderNotification::dispatchForAcceptanceIds($ids);

        return response()->json(
            Helper::formatStandardApiResponse(
                'success',
                [
                    'mode' => 'ids',
                    'sent' => $result['sent'],
                    'skipped' => $result['skipped'],
                ],
                trans_choice('admin/reports/general.reminder_sent_count', $result['sent'], ['count' => $result['sent']]),
            ),
        );
    }
}
