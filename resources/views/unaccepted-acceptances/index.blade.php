@extends('layouts/default')

@section('title')
    {{ trans('general.unaccepted_asset_report') }}
    @parent
@stop

@section('content')
    <x-container>
        <x-box name="unacceptedAcceptances" sr_only_title>
            <x-slot:table_header>
                {{ trans('general.unaccepted_asset_report') }}
            </x-slot:table_header>

            @unless ($showDeleted)
                <x-slot:bulkactions>
                    <x-table.bulk-acceptances/>
                </x-slot:bulkactions>
            @endunless

            <x-table
                name="unacceptedAcceptances"
                :api_url="route('api.unaccepted-acceptances.index', $showDeleted ? ['deleted' => 1] : [])"
                :presenter="\App\Presenters\CheckoutAcceptancePresenter::dataTableLayout()"
                buttons="acceptanceButtons"
                sort_field="created_at"
                sort_order="desc"
                export_filename="export-unaccepted-acceptances-{{ date('Y-m-d') }}"
            />
        </x-box>
        <x-shiftclick/>
    </x-container>
@stop

@section('moar_scripts')
    @include ('partials.bootstrap-table')
@stop
