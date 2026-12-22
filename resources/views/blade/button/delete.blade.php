@props([
    'item' => null,
    'route' => null,
    'count' => null,
    'type' => 'item',
    'wide' => false,
    // Shared lookup records (manufacturer, supplier, category, etc.)
    // check "still in use" across every tenant under FMCS. The
    // caller opts into the FMCS-specific tooltip by setting this
    // on their delete button invocation. See
    // Manufacturer::isDeletable and siblings.
    'sharedLookup' => false,
])

@can('delete', $item)
    <!-- start delete button component -->
    @if ((method_exists($item, 'isDeletable')) && ($item->deleted_at==''))
        @if (!$item->isDeletable())
            {{-- Shared-lookup tooltip only when all three hold:
                   1. The caller opted in via sharedLookup (true on
                      the six global-lookup detail pages).
                   2. FMCS is on (otherwise no other companies exist).
                   3. The viewer is not a superuser (superusers see
                      every tenant anyway).
                   4. The viewer's own tenant shows zero references
                      (if they see the blocker, the generic tooltip
                      suffices). --}}
            <button class="pull-right btn btn-sm btn-danger hidden-print disabled {{ $wide == 'true' ? ' btn-block btn-social' : '' }}" data-tooltip="true" data-placement="top" data-title="{{ trans($sharedLookup && \App\Models\Company::isFullMultipleCompanySupportEnabled() && ! auth()->user()?->isSuperUser() && method_exists($item, 'hasVisibleReferences') && ! $item->hasVisibleReferences() ? 'general.cannot_be_deleted_shared_lookup' : 'general.cannot_be_deleted') }}">
                <x-icon type="delete" class="fa-fw"  />
            </button>
        @else
            <button class="pull-right btn btn-sm btn-danger delete-asset{{ $wide == 'true' ? ' btn-block btn-social' : '' }}" data-toggle="modal" title="{{ ($item->assignedTo) ? trans('general.checkin_and_delete') : trans('general.delete') }}" data-title="{{ ($item->assignedTo) ? trans('general.checkin_and_delete') : trans('general.delete') }}" data-content="{{ trans('general.sure_to_delete_var', ['item' => $item->display_name]) }}" data-target="#dataConfirmModal" data-tooltip="true" data-icon="fa fa-trash" data-placement="top" onClick="return false;">
                <x-icon type="delete" class="fa-fw" />
            </button>
        @endif
    @endif
    <!-- end delete button component -->
@endif

