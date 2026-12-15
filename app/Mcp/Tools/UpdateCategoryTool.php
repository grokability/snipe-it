<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Category;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update_category')]
#[Title('Update Category')]
#[Description('Update fields on a Snipe-IT category identified by numeric ID or name')]
#[IsIdempotent]
class UpdateCategoryTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Write)) {
            return $denied;
        }

        try {
            $request->validate([
                'id' => 'nullable|integer',
                'name' => 'nullable|string|max:255',
            ]);
        } catch (ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }

        $category = $this->resolveCategory($request);

        if (! $category || ! Gate::allows('update', $category)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.category')])));
        }

        $input = $request->all();
        if ($request->filled('new_name')) {
            $input['name'] = $request->get('new_name');
        }

        $rules = array_intersect_key($category->getPreparedRules(), $input);
        try {
            $validated = Validator::make($input, $rules)->validate();
        } catch (ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }

        $category->fill(array_merge($input, $validated));

        if ($category->save()) {
            return $this->structuredResponse(
                trans('mcp.category_updated', ['name' => $category->name]),
                [
                    'success' => true,
                    'message' => trans('mcp.category_updated', ['name' => $category->name]),
                    'id' => $category->id,
                    'name' => $category->name,
                    'category_type' => $category->category_type,
                ]
            );
        }

        return Response::make(Response::error(trans('mcp.update_failed', ['error' => $category->getErrors()->first()])));
    }

    private function resolveCategory(Request $request): ?Category
    {
        if ($request->filled('id')) {
            return Category::find($request->get('id'));
        }
        if ($request->filled('name')) {
            return Category::where('name', $request->get('name'))->first();
        }

        return null;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID to identify the category'),
            'name' => $schema->string()->description('Name to identify the category'),
            'new_name' => $schema->string()->description('New name (renames the category)'),
            'category_type' => $schema->string()->description('Category type: asset, accessory, consumable, component, or license'),
            'checkin_email' => $schema->boolean()->description('Send checkin email when items are checked in'),
            'require_acceptance' => $schema->boolean()->description('Require user acceptance when checking out'),
            'use_default_eula' => $schema->boolean()->description('Use the default EULA'),
            'notes' => $schema->string()->description('Notes'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the update succeeded'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'id' => $schema->number()->description('Numeric ID of the category'),
            'name' => $schema->string()->description('Name of the category'),
            'category_type' => $schema->string()->description('Type of the category'),
        ];
    }
}
