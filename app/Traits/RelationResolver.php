<?php

namespace App\Traits;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Str;
trait RelationResolver
{
    public function __get($key)
    {
        if (Str::startsWith($key, 'resolved')) {

            $relation = Str::camel(Str::after($key, 'resolved'));

            $map = property_exists($this, 'resolvedRelations') ? $this->resolvedRelations : [];
            $backupColumn = $map[$relation] ?? "{$relation}_data";

            return $this->resolveRelationOrData($relation, $backupColumn);
        }

        return parent::__get($key);
    }

    protected function resolveRelationOrData(string $relation, string $backupColumn)
    {
        // If relation is eager loaded
        if ($this->relationLoaded($relation)) {

            $value = $this->getRelation($relation);

            // If relation is loaded BUT null (deleted record)
            if (!is_null($value)) {
                return $value;
            }

            // Fallback to snapshot
            return $this->getAttribute($backupColumn);
        }

        // Lazy-load relation safely
        if (method_exists($this, $relation)) {
            $value = $this->getRelationValue($relation);

            if (!is_null($value)) {
                return $value;
            }
        }

        // Use backup snapshot
        return $this->getAttribute($backupColumn);
    }


    protected function resolveRelationOrDataNoQuery(string $relation, string $dataAttribute)
    {
        if ($this->relationLoaded($relation)) {
            $rel = $this->getRelation($relation);
            if ($rel !== null) {
                return $rel;
            }
        }

        return $this->getAttribute($dataAttribute);
    }
}
