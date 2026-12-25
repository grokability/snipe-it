<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Statuslabel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_status_label')]
#[Title('Delete Status Label')]
#[Description('Soft-delete a Snipe-IT status label identified by numeric ID or name')]
#[IsDestructive]
class DeleteStatusLabelTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Delete)) {
            return $denied;
        }

        if (! Gate::allows('delete', Statuslabel::class)) {
            return Response::make(Response::error(trans('mcp.unauthorized')));
        }

        $request->validate([
            'id' => 'nullable|integer',
            'name' => 'nullable|string|max:255',
        ]);

        $label = $this->resolveStatusLabel($request);

        if (! $label || ! Gate::allows('delete', $label)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.status_label')])));
        }

        if (! $label->isDeletable()) {
            return Response::make(Response::error(trans('admin/statuslabels/message.assoc_assets')));
        }

        $name = $label->name;

        $label->delete();

        return $this->structuredResponse(
            trans('mcp.status_label_deleted', ['name' => $name]),
            [
                'success' => true,
                'message' => trans('mcp.status_label_deleted', ['name' => $name]),
                'name' => $name,
            ]
        );
    }

    private function resolveStatusLabel(Request $request): ?Statuslabel
    {
        if ($request->filled('id')) {
            return Statuslabel::find($request->get('id'));
        }
        if ($request->filled('name')) {
            return Statuslabel::where('name', $request->get('name'))->first();
        }

        return null;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID of the status label to delete'),
            'name' => $schema->string()->description('Name of the status label to delete'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the deletion succeeded'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'name' => $schema->string()->description('Name of the deleted status label'),
        ];
    }
}
