<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Projects\StoreProjectRequest;
use App\Http\Requests\Projects\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\ApiKey;
use App\Models\Organization;
use App\Models\Project;
use App\Notifications\AppNotification;
use App\Policies\ProjectPolicy;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\PlanLimits;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Example CRUD module demonstrating policy, validation, pagination, search and tenant scoping (APP-4).
 */
class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $this->authorizeAction($request, $organization, 'projects:read', fn () => Gate::authorize('viewAny', [Project::class, $organization]));

        $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(Project::STATUSES)],
            'sort' => ['nullable', Rule::in(['created_at', '-created_at', 'name', '-name', 'updated_at', '-updated_at'])],
            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Project::query()
            ->where('organization_id', $organization->id)
            ->with('creator:id,name');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $escaped = addcslashes($search, '%_\\');
                $q->where('name', 'ilike', '%'.$escaped.'%')
                    ->orWhere('description', 'ilike', '%'.$escaped.'%');
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $sort = (string) $request->query('sort', '-created_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        $paginator = $query->orderBy($column, $direction)->orderBy('id', $direction)->cursorPaginate(ApiResponse::perPage());

        return ApiResponse::paginated($paginator, ProjectResource::class);
    }

    public function store(StoreProjectRequest $request, PlanLimits $limits, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        $this->authorizeAction($request, $organization, 'projects:write', fn () => Gate::authorize('create', [Project::class, $organization]));

        $limits->ensureWithinLimit($organization, 'projects', $organization->projects()->count());

        $project = $organization->projects()->create([
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'status' => $request->validated('status', 'active'),
            'created_by' => $request->user()?->id,
        ]);

        $audit->record('project.created', $project, $organization->id, ['name' => $project->name]);

        return ApiResponse::data(new ProjectResource($project->load('creator')), [], 201);
    }

    public function show(Request $request, string $project): JsonResponse
    {
        $organization = $this->organization($request);
        $model = $this->project($organization, $project);
        $this->authorizeAction($request, $organization, 'projects:read', fn () => Gate::authorize('view', $model));

        return ApiResponse::data(new ProjectResource($model->load('creator')));
    }

    public function update(UpdateProjectRequest $request, string $project, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        $model = $this->project($organization, $project);
        $this->authorizeAction($request, $organization, 'projects:write', fn () => Gate::authorize('update', $model));

        $previousStatus = $model->status;
        $model->fill($request->validated())->save();
        $audit->record('project.updated', $model, $organization->id, ['fields' => array_keys($request->validated())]);

        if ($model->status !== $previousStatus && $model->creator && $model->creator->id !== $request->user()?->id) {
            $model->creator->notify(new AppNotification(
                category: 'projects',
                title: 'Project status changed',
                message: $model->name.' is now '.$model->status.'.',
                url: rtrim((string) config('app.frontend_url'), '/').'/'.$organization->slug.'/projects',
                organizationId: $organization->id,
            ));
        }

        return ApiResponse::data(new ProjectResource($model->load('creator')));
    }

    public function destroy(Request $request, string $project, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        $model = $this->project($organization, $project);
        $this->authorizeAction($request, $organization, 'projects:write', fn () => Gate::authorize('delete', $model));

        $model->delete();
        $audit->record('project.deleted', null, $organization->id, ['project_id' => $model->id, 'name' => $model->name]);

        return ApiResponse::data(['deleted' => true]);
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }

    /**
     * Look up a project inside the current organization only, so other tenants' IDs return 404 (ORG-4).
     */
    private function project(Organization $organization, string $id): Project
    {
        $project = Project::query()
            ->where('organization_id', $organization->id)
            ->where('id', $id)
            ->first();

        if ($project === null) {
            throw ApiException::notFound();
        }

        return $project;
    }

    private function authorizeAction(Request $request, Organization $organization, string $scope, callable $policy): void
    {
        /** @var ApiKey|null $apiKey */
        $apiKey = $request->attributes->get('api_key');

        if ($apiKey !== null) {
            if (! app(ProjectPolicy::class)->apiKeyAllows($apiKey, $scope, $organization)) {
                throw ApiException::make('insufficient_scope', 'This API key does not have the '.$scope.' scope.', 403);
            }

            return;
        }

        $policy();
    }
}
