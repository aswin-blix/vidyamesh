<?php

namespace App\Platform\CustomFields\Http\Controllers;

use App\Platform\Access\PermissionResolver;
use App\Platform\CustomFields\CustomFieldEntity;
use App\Platform\CustomFields\CustomFields;
use App\Platform\CustomFields\FieldDefinitions;
use App\Platform\CustomFields\Http\Requests\SaveFieldRequest;
use App\Platform\CustomFields\Http\Resources\CustomFieldResource;
use App\Platform\CustomFields\Models\CustomFieldDefinition;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use InvalidArgumentException;

/**
 * A school's custom fields, per entity. Forms read the active fields of an entity with
 * that entity's view permission; managing them needs `custom_fields.field.manage`.
 */
class CustomFieldController
{
    public function __construct(
        private readonly CustomFields $fields,
        private readonly FieldDefinitions $definitions,
        private readonly Tenancy $tenancy,
        private readonly PermissionResolver $permissions,
    ) {}

    /** The entities this school can add fields to, for the settings screen. */
    public function entities(): JsonResponse
    {
        $this->schoolOnly();

        $counts = CustomFieldDefinition::query()->active()->pluck('entity')->countBy();

        return response()->json([
            'data' => array_values(array_map(fn (CustomFieldEntity $entity) => [
                'key' => $entity->key,
                'label' => (string) __($entity->label),
                'fields' => (int) ($counts[$entity->key] ?? 0),
                'limit' => CustomFields::LIMIT,
            ], CustomFields::entities())),
        ]);
    }

    public function index(Request $request, string $entity): AnonymousResourceCollection
    {
        $definition = $this->entity($entity);
        $manages = $this->permissions->has('custom_fields.field.view') || $this->permissions->has('custom_fields.field.manage');
        abort_unless($manages || $this->permissions->has($definition->viewPermission), 403);

        $withArchived = $manages && $request->boolean('archived');
        $fields = $this->fields->definitions($entity, $withArchived);

        if ($manages) {
            $fields->each(fn (CustomFieldDefinition $field) => $field->setAttribute('in_use', $this->fields->inUse($field)));
        }

        return CustomFieldResource::collection($fields);
    }

    public function store(SaveFieldRequest $request, string $entity): JsonResponse
    {
        $this->entity($entity);

        return $this->present($this->definitions->create($entity, $request->field()), 201);
    }

    public function update(SaveFieldRequest $request, string $entity, CustomFieldDefinition $field): JsonResponse
    {
        $this->belongs($entity, $field);

        return $this->present($this->definitions->update($field, $request->field()));
    }

    public function archive(string $entity, CustomFieldDefinition $field): JsonResponse
    {
        $this->belongs($entity, $field);

        return $this->present($this->definitions->archive($field));
    }

    public function restore(string $entity, CustomFieldDefinition $field): JsonResponse
    {
        $this->belongs($entity, $field);

        return $this->present($this->definitions->restore($field));
    }

    public function reorder(Request $request, string $entity): JsonResponse
    {
        $this->entity($entity);
        /** @var array{fields: list<string>} $data */
        $data = $request->validate(['fields' => ['present', 'array', 'max:'.CustomFields::LIMIT], 'fields.*' => ['string', 'size:26', 'distinct']]);
        $this->definitions->reorder($entity, $data['fields']);

        return response()->json(null, 204);
    }

    private function present(CustomFieldDefinition $field, int $status = 200): JsonResponse
    {
        $field->setAttribute('in_use', $this->fields->inUse($field));

        return (new CustomFieldResource($field))->response()->setStatusCode($status);
    }

    private function entity(string $key): CustomFieldEntity
    {
        $this->schoolOnly();

        try {
            return CustomFields::entityDefinition($key);
        } catch (InvalidArgumentException) {
            abort(404);
        }
    }

    private function belongs(string $entity, CustomFieldDefinition $field): void
    {
        $this->entity($entity);
        abort_unless($field->entity === $entity, 404);
    }

    private function schoolOnly(): void
    {
        abort_unless($this->tenancy->require()->isSchool(), 404);
    }
}
