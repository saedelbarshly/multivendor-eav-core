<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use JsonException;

class ModelCast implements CastsAttributes
{
    /** @var class-string<Model> */
    protected string $modelClass;
    /** @var bool when true, cast to a collection of models */
    protected bool $multiple;
    /**
     * @param class-string<Model> $modelClass
     * @param string|null $multiple Pass "multiple" to enable collection mode.
     */
    public function __construct(string $modelClass, ?string $multiple = null)
    {
        $this->modelClass = $modelClass;
        $this->multiple   = ($multiple === 'multiple');
    }
    /**
     * @return Model|EloquentCollection<Model>|null
     */
    public function get($model, string $key, $value, array $attributes): Model|EloquentCollection|null
    {
        $data = ($value === null || $value === '') ? null : $this->normalizeArray($value);

        return match (true) {
            $data === null    => null,
            $this->multiple   => $this->resolveCollection($data),
            default           => $this->resolveSingle($data),
        };
    }

    /**
     * Resolve a "multiple" payload into an EloquentCollection.
     *
     * @return EloquentCollection<Model>
     */
    private function resolveCollection(array $data): EloquentCollection
    {
        // Why: malformed payload for "multiple" — must be a list.
        if (!array_is_list($data)) {
            return new EloquentCollection();
        }

        $items = [];
        foreach ($data as $row) {
            if (is_array($row)) {
                $items[] = $this->buildModel($row);
            }
        }

        return new EloquentCollection($items);
    }

    /**
     * Resolve a single-model payload.
     */
    private function resolveSingle(array $data): ?Model
    {
        return is_array($data) ? $this->buildModel($data) : null;
    }
    /**
     * @param mixed $value
     * @return mixed
     */
    public function set($model, string $key, $value, array $attributes): string|null
    {
        return $this->multiple
            ? $this->setFromCollection($value)
            : $this->setFromSingle($value);
    }

    /**
     * Serialize a single model/array/scalar value for storage.
     */
    private function setFromSingle(mixed $value): string|null
    {
        if ($value instanceof Model) {
            return $this->toJson($this->modelToArray($value));
        }

        if ($value === null) {
            return null;
        }

        if (is_array($value)) {
            unset($value['translations']);
            return $this->toJson($value);
        }

        return (string) $value;
    }

    /**
     * Serialize a collection / array-of-models payload for storage.
     * Accepts EloquentCollection<Model>|Model[]|array[]|null.
     */
    private function setFromCollection(mixed $value): string|null
    {
        if ($value === null) {
            return null;
        }

        $items = $value instanceof EloquentCollection ? $value->all() : (array) $value;

        $payload = [];
        foreach ($items as $item) {
            if ($item instanceof Model) {
                $payload[] = $this->modelToArray($item);
            } elseif (is_array($item)) {
                unset($item['translations']);
                $payload[] = $item;
            }
        }

        return $this->toJson($payload);
    }
    /**
     * Build a model instance from raw attribute array.
     */
    protected function buildModel(array $data): Model
    {
        unset($data['translations']);
        /** @var Model $instance */
        $instance = new $this->modelClass();
        // Why: setRawAttributes avoids fillable/guarded and marks as "exists=false"
        $instance->setRawAttributes($data, true);
        // Ensure empty translations relation exists to prevent lazy loads.
        if (method_exists($instance, 'setRelation')) {
            $instance->setRelation('translations', new EloquentCollection());
        }
        return $instance;
    }
    /**
     * Convert DB payload to array safely, or null on failure.
     */
    protected function normalizeArray(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value)) {
            try {
                /** @var mixed $decoded */
                $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                return null;
            }
            return is_array($decoded) ? $decoded : null;
        }
        // Attempt coarse cast
        return is_object($value) ? (array) $value : null;
    }
    /**
     * Serialize to JSON with sane defaults.
     */
    protected function toJson(array $payload): string
    {
        try {
            return json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
            );
        } catch (JsonException $e) {
            // Why: keep DB write consistent even if encoding failed; last-resort fallback.
            return json_encode([], JSON_UNESCAPED_UNICODE);
        }
    }
    /**
     * Convert model to attribute array with relations stripped.
     */
    protected function modelToArray(Model $m): array
    {
        $arr = $m->withoutRelations()->attributesToArray();
        unset($arr['translations']);
        return $arr;
    }
}
