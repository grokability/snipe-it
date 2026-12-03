<?php

namespace App\Presenters;

use App\Enums\ActionType;

/**
 * ActionlogPresenter.
 *
 * @property ?string $filename
 * @property ?string $log_meta
 *
 * @method string uploads_file_url()
 * @method string itemType()
 */
class ActionlogPresenter extends Presenter
{
    public function adminuser()
    {
        if ($user = $this->model->user) {
            if (empty($user->deleted_at)) {
                return $user->present()->nameUrl();
            }

            // The user was deleted
            return '<del>'.e($user->display_name).'</del> ('.trans('general.deleted').')';
        }

        return '';
    }

    public function item()
    {
        if ($item = $this->model->item) {
            if (empty($item->deleted_at)) {
                return $this->model->item->present()->nameUrl();
            }

            // The item was deleted
            return '<del>'.e($item->name).'</del> ('.trans('general.deleted').')';
        }

        return '';
    }

    public function icon()
    {

        // User related icons
        if ($this->itemType() == 'user') {

            if ($this->action_type == '2fa reset') {
                return 'fa-solid fa-mobile-screen';
            }

            if ($this->action_type == 'create') {
                return 'fa-solid fa-user-plus';
            }

            if ($this->action_type == 'merged') {
                return 'fa-solid fa-people-arrows';
            }

            if ($this->action_type == 'delete') {
                return 'fa-solid fa-user-minus';
            }

            if ($this->action_type == 'upload deleted') {
                return 'fa-solid fa-trash';
            }

            if ($this->action_type == 'update') {
                return 'fa-solid fa-user-pen';
            }

            return 'fa-solid fa-user';
        }

        // Everything else
        if ($this->action_type == 'create') {
            return \App\Helpers\IconHelper::icon($this->itemType()) ?? 'fa-solid fa-plus';
        }

        if ($this->action_type == 'merged') {
            return 'fa-solid fa-code-merge';
        }

        if (($this->action_type == 'delete') || ($this->action_type == 'upload deleted')) {
            return 'fa-solid fa-trash';
        }

        if ($this->action_type == 'update') {
            return 'fa-solid fa-pen';
        }

        if ($this->action_type == 'restore') {
            return 'fa-solid fa-trash-arrow-up';
        }

        if ($this->action_type == 'uploaded') {
            if ($this->filename != '') {
                return \App\Helpers\Helper::filetype_icon($this->filename);
            }

            return \App\Helpers\IconHelper::icon('upload') ?? 'fas fa-paperclip';
        }

        if ($this->action_type == 'checkout') {
            return 'fa-solid fa-rotate-left';
        }

        if ($this->action_type == 'checkin from') {
            return 'fa-solid fa-rotate-right';
        }

        if ($this->action_type == 'note added') {
            return 'fas fa-sticky-note';
        }

        if ($this->action_type == 'audit') {
            return 'fas fa-clipboard-check';
        }

        // QuantityAdjust splits three ways by delta sign. Zero-delta is
        // an audit-only confirmation (matches actionType()'s "confirmed
        // quantity" label swap), so it shares the audit icon. Positive
        // and negative deltas get plus / minus so the history row's
        // icon telegraphs whether qty went up or down at a glance.
        if ($this->action_type == ActionType::QuantityAdjust->value) {
            $delta = (int) $this->quantity;
            if ($delta > 0) {
                return 'fa-solid fa-plus';
            }
            if ($delta < 0) {
                return 'fa-solid fa-minus';
            }

            return 'fas fa-clipboard-check';
        }

        // License seat-count changes from the edit-form path (not the
        // adjust-quantity flow) also want +/- icons so the history tab
        // reads consistently regardless of which path added / removed
        // the seats.
        if ($this->action_type == ActionType::AddSeats->value) {
            return 'fa-solid fa-plus';
        }

        if ($this->action_type == ActionType::DeleteSeats->value) {
            return 'fa-solid fa-minus';
        }

        return 'fa-solid fa-rotate-right';

    }

    /**
     * Human-readable labels of fields that changed in this log entry, for
     * the Recent Activity timeline's inline summary. Returns only field
     * names. For custom fields encrypted at the column level the name is
     * still returned (the viewer learns which field changed) but values
     * are never surfaced here, so no `assets.view.encrypted_custom_fields`
     * gate is required at this layer. Any future variant that reveals
     * old/new values must gate the value with that permission - see
     * ActionlogsTransformer::transformActionlog() for the masking pattern.
     */
    public function changedFieldLabels(): array
    {
        if (empty($this->log_meta)) {
            return [];
        }

        $meta = json_decode($this->log_meta, true);
        if (! is_array($meta)) {
            return [];
        }

        static $customFields = null;
        if ($customFields === null) {
            $customFields = \App\Models\CustomField::pluck('name', 'db_column');
        }

        $labels = [];
        foreach ($meta as $key => $diff) {
            // Skip audit-only snapshot payloads and scalar metadata.
            if ($key === '_audit_snapshot' || ! is_array($diff) || ! array_key_exists('old', $diff)) {
                continue;
            }

            if (str_starts_with($key, '_snipeit_')) {
                $labels[] = $customFields[$key] ?? $key;

                continue;
            }

            $labels[] = $key;
        }

        return $labels;
    }

    public function actionType()
    {
        // Zero-delta QuantityAdjust entries are audit-only submissions.
        // The operator counted the shelf and confirmed the on-hand qty
        // matches the DB. Rendering these as "adjusted quantity" with a
        // blank change column is confusing. Surface them as "confirmed
        // quantity" instead. The underlying action_type value stays
        // 'adjusted quantity' so filters and reports keep working.
        if ($this->action_type === ActionType::QuantityAdjust->value && (int) $this->quantity === 0) {
            return mb_strtolower(trans('general.confirmed_quantity'));
        }

        return mb_strtolower(trans('general.'.str_replace(' ', '_', $this->action_type)));
    }

    public function target()
    {
        $target = null;
        // On an upload, the "thing acted on" from the viewer's perspective
        // is the file, not the asset the file was uploaded to. Render the
        // filename as a link to the download endpoint when one is available.
        if ($this->action_type == 'uploaded') {
            if ($this->filename != '') {
                return '<a href="' . e($this->uploads_file_url()) . '">' . e($this->filename) . '</a>';
            }

            return '';
        } elseif (($this->action_type == 'accepted') || ($this->action_type == 'declined')) {
            // If we are logging an accept/reject, the target is not stored directly,
            // so we access it through who the item is assigned to.
            // FIXME: On a reject it's not assigned to anyone.
            $target = $this->model->item->assignedTo;
        } elseif ($this->action_type == 'requested') {
            if ($this->model->user) {
                $target = $this->model->user;
            }
        } elseif ($this->model->target) {
            // Otherwise, we'll just take the target of the log.
            $target = $this->model->target;
        }

        if ($target) {
            if (empty($target->deleted_at)) {
                return $target->present()->nameUrl();
            }

            return '<del>'.e($target->display_name).'</del>';
        }

        return '';
    }
}
