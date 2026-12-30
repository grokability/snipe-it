<?php

namespace App\Livewire;

use App\Helpers\Helper;
use App\Models\Company;
use App\Models\Setting;
use App\Rules\ExternalUrl;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;
use Osama\LaravelTeamsNotification\TeamsNotification;

class IntegrationSettingsForm extends Component
{
    public $webhook_endpoint;

    public $webhook_channel;

    public $webhook_botname;

    public $isDisabled = 'disabled';

    public $webhook_name;

    public $webhook_link;

    public $webhook_placeholder;

    public $webhook_icon;

    public $webhook_selected;

    public $teams_webhook_deprecated;

    public array $webhook_text;

    public ?Company $company = null;

    public $save_button;

    public array $savedWebhook = [];

    public $webhook_endpoint_rules;

    public ?string $warning = null;

    public ?string $success = null;

    public ?string $error = null;

    protected function rules(): array
    {
        return [
            'webhook_selected' => 'required|in:slack,general,google,microsoft',
            'webhook_endpoint' => [
                'nullable',
                'required_with:webhook_channel',
                'url',
                new ExternalUrl('app.webhook_allow_internal_targets'),
            ],
            'webhook_channel' => 'required_with:webhook_endpoint|starts_with:#|nullable',
            'webhook_botname' => 'string|nullable',
        ];
    }

    /**
     * Route-level middleware on the notifications settings page requires
     * superuser, but snapshot replay to POST /livewire/update bypasses
     * that gate. Without this check, a low-privilege user with a valid
     * snapshot could invoke testWebhook / clearSettings / submit and
     * mutate global webhook configuration or exfiltrate the configured
     * webhook_endpoint / channel through the render payload.
     */
    public function boot(): void
    {
        if (! auth()->user()?->isSuperUser()) {
            abort(403);
        }
    }

    public function mount(?Company $company = null)
    {
        if ($company?->exists) {
            $this->company = $company;
        }

        $this->webhook_text = [
            'slack' => [
                'name' => trans('admin/settings/general.slack'),
                'icon' => 'fab fa-slack',
                'placeholder' => 'https://hooks.slack.com/services/XXXXXXXXXXXXXXXXXXXXX',
                'link' => 'https://api.slack.com/messaging/webhooks',
            ],
            'general' => [
                'name' => trans('admin/settings/general.general_webhook'),
                'icon' => 'fab fa-hashtag',
                'placeholder' => trans('general.url'),
                'link' => '',
            ],
            'google' => [
                'name' => trans('admin/settings/general.google_workspaces'),
                'icon' => 'fa-brands fa-google',
                'placeholder' => 'https://chat.googleapis.com/v1/spaces/xxxxxxxx/messages?key=xxxxxx',
                'link' => 'https://developers.google.com/chat/how-tos/webhooks#register_the_incoming_webhook',
            ],
            'microsoft' => [
                'name' => trans('admin/settings/general.ms_teams'),
                'icon' => 'fa-brands fa-microsoft',
                'placeholder' => 'https://abcd.webhook.office.com/webhookb2/XXXXXXX',
                'link' => 'https://support.microsoft.com/en-us/office/create-incoming-webhooks-with-workflows-for-microsoft-teams-8ae491c7-0394-4861-ba59-055e33f75498',
            ],
        ];

        $this->loadWebhookSettings();
        $this->updatedWebhookSelected();

        $this->save_button = trans('general.save');

        if ($this->webhook_endpoint != null && $this->webhook_channel != null) {
            $this->isDisabled = '';
        }
    }

    public function updated($field)
    {
        // anything changes; then clear the success message (and error message)
        $this->success = null;
        $this->error = null;
        $this->validateOnly($field);

    }

    public function updatedWebhookSelected(): void
    {
        if (! is_string($this->webhook_selected) || ! isset($this->webhook_text[$this->webhook_selected])) {
            return;
        }

        $this->webhook_name = $this->webhook_text[$this->webhook_selected]['name'];
        $this->webhook_icon = $this->webhook_text[$this->webhook_selected]['icon'];
        $this->webhook_placeholder = $this->webhook_text[$this->webhook_selected]['placeholder'];
        $this->webhook_link = $this->webhook_text[$this->webhook_selected]['link'];

        if ($this->webhook_selected === $this->savedWebhook['selected']) {
            $this->webhook_endpoint = $this->savedWebhook['endpoint'];
            $this->webhook_channel = $this->savedWebhook['channel'];
            $this->webhook_botname = $this->savedWebhook['botname'];
        } else {
            $this->webhook_endpoint = null;
            $this->webhook_channel = null;
            $this->webhook_botname = null;
        }

        $this->updatedWebhookEndpoint();

        if ($this->webhook_selected != 'slack') { // TODO: hrm. Wouldn't we want to test all of them? Or at least some of them? Maybe not "generic webhook"?
            $this->isDisabled = '';
            $this->save_button = trans('general.save');
        }
    }

    public function updatedWebhookEndpoint(): void
    {
        if (in_array($this->webhook_selected, ['microsoft', 'google'], true)
            && filled($this->webhook_endpoint)
            && blank($this->webhook_channel)) {
            $this->webhook_channel = '#NA';
        }

        $this->teams_webhook_deprecated = Helper::isDeprecatedTeamsWebhook($this->webhook_selected, $this->webhook_endpoint);
        $this->warning = $this->teams_webhook_deprecated
            ? trans('admin/settings/message.webhook.ms_teams_deprecation')
            : null;
    }

    public function render()
    {
        if (empty($this->webhook_endpoint) || empty($this->webhook_channel)) {
            $this->isDisabled = 'disabled';
            $this->save_button = trans('admin/settings/general.webhook_presave');
        }

        return view('livewire.integration-settings-form');

    }

    public function clearSettings(): void
    {
        $this->saveWebhook(clear: true);
    }

    public function submit(): void
    {
        $this->saveWebhook(clear: false);
    }

    private function saveWebhook(bool $clear): void
    {
        if (Helper::isDemoMode()) {
            $this->error = trans('general.feature_disabled');

            return;
        }

        if ($clear) {
            $this->webhook_endpoint = '';
            $this->webhook_channel = '';
            $this->webhook_botname = '';
            $this->updatedWebhookEndpoint();
        }

        $this->validate();
        $source = $this->webhookSource();
        $source->webhook_selected = $this->webhook_selected;
        $source->webhook_endpoint = $this->webhook_endpoint;
        $source->webhook_channel = $this->webhook_channel;
        $source->webhook_botname = $this->webhook_botname;

        if (! $source->save()) {
            $source->refresh();
            $this->success = null;
            $this->error = trans('admin/settings/message.update.error');

            return;
        }

        $this->loadWebhookSettings();
        $this->error = null;
        $this->success = trans('admin/settings/message.update.success');
    }

    public function universalWebhookTest()
    {
        $executed = RateLimiter::attempt(
            key: 'test-connection:'.auth()->id(),
            maxAttempts: 5,
            decaySeconds: 60,
            callback: function () {
                $validator = Validator::make(
                    ['webhook_endpoint' => $this->webhook_endpoint],
                    ['webhook_endpoint' => ['required', 'url', new ExternalUrl('app.webhook_allow_internal_targets')]],
                );

                if ($validator->fails()) {
                    $this->isDisabled = 'disabled';
                    $this->save_button = trans('admin/settings/general.webhook_presave');

                    $this->error = $validator->errors()->first('webhook_endpoint');

                    return;
                }
                $this->error = '';
                $this->success = '';

                $payload = match ($this->webhook_selected) {
                    'slack', 'general' => [
                        'channel' => e($this->webhook_channel),
                        'text' => trans('general.webhook_test_msg', ['app' => $this->webhook_name]),
                        'username' => e($this->webhook_botname),
                        'icon_emoji' => ':heart:',
                    ],
                    'google' => [
                        'text' => trans('general.webhook_test_msg', ['app' => $this->webhook_name]),
                    ],
                    'microsoft' => [
                        '@type' => 'MessageCard',
                        '@context' => 'http://schema.org/extensions',
                        'summary' => trans('mail.snipe_webhook_summary'),
                        'title' => trans('mail.snipe_webhook_test'),
                        'text' => trans('general.webhook_test_msg', ['app' => $this->webhook_name]),
                    ],
                    default => throw new \Exception('Unknown provider')
                };

                $status_code = null;

                try {
                    if ($this->webhook_selected == 'microsoft' && ! $this->teams_webhook_deprecated) {
                        // new-fangled webhook - use package
                        $notification = new TeamsNotification($this->webhook_endpoint);
                        $message = trans('general.webhook_test_msg', ['app' => $this->webhook_name]);
                        $status_code = $notification->success()->sendMessage($message);
                    } else {
                        $response = Http::withHeaders([
                            'content-type' => 'application/json',
                        ])->withOptions(['allow_redirects' => false])
                            ->post($this->webhook_endpoint, $payload); /* ->throw() */
                        $status_code = $response->status();
                    }

                    if ($status_code >= 300 && $status_code < 400) {
                        // these, still, might happen. It seems like allow_redirects being false just doesn't follow them, it doesn't cause an Exception on them.
                        $this->error = trans('admin/settings/message.webhook.error_redirect', ['endpoint' => $this->webhook_endpoint]);
                        // TODO: one possibliity here is to re-throw so that everything goes back through the exception handler?
                    } elseif ($status_code >= 400 && $status_code < 500) {
                        // this _shouldn't_ happen because the "->throw()" should catch it
                        $this->error = trans('admin/settings/message.webhook.error_redirect', ['endpoint' => $this->webhook_endpoint]);
                    } elseif ($status_code >= 500) {
                        // this _shouldn't_ happen because the "->throw()" should catch it
                        $this->error = trans('admin/settings/message.webhook.error_server');
                    } elseif ($status_code >= 200 && $status_code < 300) {
                        $this->isDisabled = '';
                        $this->save_button = trans('general.save');

                        $this->success = trans('admin/settings/message.webhook.success', ['webhook_name' => $this->webhook_name]);

                        return true; // This is just for EqualTiming to use; this method on this controller doesn't actually return anything
                    } else {
                        throw new \Exception(trans('admin/settings/message.webhook.error_misc'));
                    }

                } catch (\Exception $e) {
                    Log::warning('Webhook test failed', [
                        'endpoint' => $this->webhook_endpoint,
                        'app' => $this->webhook_name,
                        'exception' => $e::class,
                        'message' => $e->getMessage(),
                        'file' => $e->getFile(),
                        'line' => $e->getLine(),
                    ]);

                    $this->isDisabled = 'disabled';
                    $this->save_button = trans('admin/settings/general.webhook_presave');

                    $this->error = trans('admin/settings/message.webhook.error', [
                        'error_message' => $e->getMessage(),
                        'app' => $this->webhook_name,
                    ]);

                    return false;
                }
            },
        );

        if (! $executed) {
            $this->addError('connection', trans('admin/settings/general.rate_limited'));
        }
    }

    protected function webhookSource(): Company|Setting
    {
        return $this->company?->exists ? $this->company : Setting::getSettings();
    }

    protected function loadWebhookSettings(): void
    {
        $source = $this->webhookSource();

        $this->webhook_selected = $source->webhook_selected ?: 'slack';
        $this->webhook_endpoint = $source->webhook_endpoint;
        $this->webhook_channel = $source->webhook_channel;
        $this->webhook_botname = $source->webhook_botname;

        $this->savedWebhook = [
            'selected' => $this->webhook_selected,
            'endpoint' => $this->webhook_endpoint,
            'channel' => $this->webhook_channel,
            'botname' => $this->webhook_botname,
        ];

    }
}
