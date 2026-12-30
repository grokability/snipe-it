<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Asset;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_user_assets')]
#[Title('Get User Assets')]
#[Description('Return all assets currently checked out to a Snipe-IT user')]
#[IsReadOnly]
class GetUserAssetsTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Read)) {
            return $denied;
        }

        if (! Gate::allows('view', User::class)) {
            return Response::make(Response::error(trans('mcp.unauthorized')));
        }

        if (! Gate::allows('view', Asset::class)) {
            return Response::make(Response::error(trans('mcp.unauthorized')));
        }

        $request->validate([
            'id' => 'required|integer',
        ]);

        $user = User::find($request->get('id'));

        if (! $user || ! Gate::allows('view', $user)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.user')])));
        }

        $assets = Asset::where('assigned_to', $user->id)
            ->where('assigned_type', User::class)
            ->with('model', 'status', 'location')
            ->get();

        $data = $assets->map(fn ($asset) => [
            'id' => $asset->id,
            'asset_tag' => $asset->asset_tag,
            'name' => $asset->name,
            'serial' => $asset->serial,
            'model' => $asset->model?->name,
            'status' => $asset->status?->name,
        ])->values()->all();

        return $this->structuredResponse(
            trans('mcp.user_assets_found', ['count' => count($data), 'username' => $user->username]),
            [
                'user_id' => $user->id,
                'username' => $user->username,
                'total' => count($data),
                'assets' => $data,
            ]
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID of the user whose assets should be listed (required)'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'user_id' => $schema->number()->description('Numeric ID of the user')->required(),
            'username' => $schema->string()->description('Username of the user')->required(),
            'total' => $schema->number()->description('Total number of assets checked out to the user')->required(),
            'assets' => $schema->array()->description('List of checked-out assets'),
        ];
    }
}
