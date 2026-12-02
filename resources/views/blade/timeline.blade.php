{{-- Timeline block for a Loggable model's info tab. Hidden from print
     because the print view already includes the full history table.
     The explicit `fa` class is for AdminLTE's `.timeline > li > .fa`
     selector; our icons come from the presenter as `fa-solid fa-foo`
     which AdminLTE's circle styling does not match on its own. --}}
@props([
    'item',
    'limit' => 8,
    'viewAllRoute' => null,
])

@php
    $entries = $item->history()->latest()->limit($limit)->get();
@endphp

@if ($entries->isNotEmpty())
    <x-well class="hidden-print">
        <div class="timeline-heading">
            <h3 class="box-title" style="margin: 0;">
                <i class="fa-solid fa-clock-rotate-left fa-fw" aria-hidden="true"></i>
                {{ trans('general.recent_activity') }}
            </h3>
            @if ($viewAllRoute)
                <a href="{{ $viewAllRoute }}" class="pull-right">{{ trans('general.view_all') }}</a>
            @endif
        </div>
        <hr style="margin: 10px 0 20px;">

        <ul class="timeline">
            @php $lastDate = null; @endphp
            @foreach ($entries as $entry)
                @php $entryDate = optional($entry->created_at)->toDateString(); @endphp
                @if ($entryDate !== $lastDate)
                    @php $lastDate = $entryDate; @endphp
                    <li class="time-label">
                        <span class="bg-aqua">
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
                        <span class="time" title="{{ Helper::getFormattedDateObject($entry->created_at, 'datetime', false) }}">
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
                            @endif
                            {{ $entry->present()->actionType() }}
                            @php $target = $entry->present()->target(); @endphp
                            @if ($target)
                                {!! $target !!}
                            @endif
                        </h3>
                        @if ($entry->note)
                            <div class="timeline-body">
                                {{ $entry->note }}
                            </div>
                        @endif
                    </div>
                </li>
            @endforeach
            <li><i class="fa fa-regular fa-clock" aria-hidden="true"></i></li>
        </ul>
    </x-well>
@endif
