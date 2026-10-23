<!-- Asset Model -->
<div id="{{ $fieldname }}" class="form-group{{ $errors->has($fieldname) ? ' has-error' : '' }}">

    <label for="{{ $fieldname }}" class="col-md-3 control-label">{{ $translated_name }}</label>

    <div class="col-md-7">
        @include('partials.select/dropdowns/category-select')
    </div>
    <div class="col-md-1 col-sm-1 text-left">
        @can('create', \App\Models\Category::class)
            @if ((!isset($hide_new)) || ($hide_new!='true'))
                <x-button.modal-add :routeArgs="['type' => 'category', 'category_type' => isset($category_type) ? $category_type : 'assets']" target="category_select_id"/>
            @endif
        @endcan
    </div>


    <div class="col-md-8 col-md-offset-3"><x-form.error :name="$fieldname" /></div>

    <div class="col-md-8 col-md-offset-3"><x-form.error name="category_type" /></div>
</div>
