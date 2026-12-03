{{-- Timeline block for a Loggable model's info tab. Hidden from print
     because the print view already includes the full history table.
     The explicit `fa` class is for AdminLTE's `.timeline > li > .fa`
     selector; our icons come from the presenter as `fa-solid fa-foo`
     which AdminLTE's circle styling does not match on its own. --}}
@props([
    'item',
    'limit' => 5,
])

@can('history', $item)
    @if (($entries = $item->recentHistory($limit))->isNotEmpty())
        <x-well class="hidden-print" id="timeline" data-hideable="timeline">
        <div class="timeline-heading">
            <h4>
                <x-icon type="history"/>
                {{ trans('general.recent_activity') }}
            </h4>
        </div>


        <ul class="timeline">
            @php $lastDate = null; @endphp
            @foreach ($entries as $entry)
                @php $entryDate = optional($entry->created_at)->toDateString(); @endphp
                @if ($entryDate !== $lastDate)
                    @php $lastDate = $entryDate; @endphp
                    <li class="time-label">
                        <span class="bg-aqua" style="background-color: var(--main-theme-color) !important">
                            @if ($entry->created_at?->isToday())
                                {{ trans('datepicker.today') }}
                            @else
                                {{ Helper::getFormattedDateObject($entry->created_at, 'date', false) }}
                            @endif
                        </span>
                    </li>
                @endif
                <li>
                    <i class="fa {{ $entry->present()->icon() }}" aria-hidden="true"></i>
                    <div class="timeline-item">
                        <span class="time" data-tooltip="true" title="{{ Helper::getFormattedDateObject($entry->created_at, 'datetime', false) }}">
                            <i class="fa fa-regular fa-clock" aria-hidden="true"></i>
                            {{ $entry->created_at?->diffForHumans(['parts' => 1]) }}
                        </span>
                        <h3 class="timeline-header">
                            @if ($entry->adminuser)
                                @if (empty($entry->adminuser->deleted_at))
                                    {!! $entry->adminuser->present()->nameUrl() !!}
                                @else
                                    <del>{{ $entry->adminuser->display_name }}</del>
                                @endif
                                    -
                            @endif
                            {{ $entry->present()->actionType() }}
                            @php
                                $logItem = $entry->item;
                                $showItem = $logItem && ! $logItem->is($item);
                                $logTarget = $entry->target;
                                // Lifecycle events on the host (create/update/delete/restore
                                // of this very item) record the host's parent as "target"
                                // for cross-page history linking. On the host's own detail
                                // page that parent is already the page context, so suppress it.
                                $isHostLifecycle = in_array($entry->action_type, ['create', 'update', 'delete', 'restore'], true)
                                    && $logItem
                                    && method_exists($logItem, 'is')
                                    && $logItem->is($item);
                                $showTarget = $entry->action_type === 'uploaded'
                                    || (! $isHostLifecycle
                                        && $logTarget
                                        && method_exists($logTarget, 'is')
                                        && ! $logTarget->is($item)
                                        && (! $entry->adminuser || ! $logTarget->is($entry->adminuser)));
                            @endphp
                            @if ($showItem)
                                {!! $entry->present()->item() !!}
                            @endif
                            @if ($showTarget)
                                {!! $entry->present()->target() !!}
                            @endif
                        </h3>
                        @if ($entry->action_type === 'update')
                            @php $changedLabels = $entry->present()->changedFieldLabels(); @endphp
                            @if (! empty($changedLabels))
                                <div class="timeline-body text-muted">
                                    {{ trans('general.changed') }}: {{ implode(', ', $changedLabels) }}
                                </div>
                            @endif
                        @endif
                        @if ($entry->note)
                            <div class="timeline-body">
                                {{ $entry->note }}
                            </div>
                        @endif
                    </div>
                </li>
            @endforeach
            @if (($remaining = $item->additionalHistoryCount($limit)) > 0)
                <li><i class="fa fa-regular fa-clock" aria-hidden="true"></i>
                    <div class="timeline-item">
                        <h3 class="timeline-header" style="border-bottom: 0px">
                            <a href="#history"
                               class="timeline-footer"
                               onclick="event.preventDefault(); jQuery('.snipetab > a[href=\'#history\']').click();">
                                {{ trans('general.count_more', ['count' => $remaining]) }}
                            </a>
                        </h3>
                    </div>
                </li>
            @endif

        </ul>
    </x-well>
@endif
@endcan
