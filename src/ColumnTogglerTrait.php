<?php

declare(strict_types = 1);

namespace DigitalCreative\ColumnToggler;

use Laravel\Nova\Fields\Field;
use Laravel\Nova\Fields\FieldCollection;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;

/**
 * @mixin Resource
 */
trait ColumnTogglerTrait
{
    public function serializeForIndex(NovaRequest $request, $fields = null)
    {
        $indexFields = $fields ?? parent::indexFields($request);

        $columns = $indexFields->map(fn (Field $field) => [
            'attribute' => $this->generateAttributeName($field),
            'label' => $field->name,
            'visible' => data_get($field->meta(), 'columnToggleVisible', true),
        ]);

        return array_merge(parent::serializeForIndex($request, $this->filterFields($request, $indexFields)), [
            'columnToggler' => $columns,
        ]);
    }

    public function indexFields(NovaRequest $request): FieldCollection
    {
        return $this->filterFields($request, parent::indexFields($request));
    }

    private function filterFields(NovaRequest $request, FieldCollection $fields): FieldCollection
    {
        return $fields->when(
            value: $request->has('columnToggler') && !$request->routeIs('nova.column-toggler.fields'),
            callback: function (FieldCollection $fields) use ($request) {

                $value = $request->input('columnToggler');

                /**
                 * If the value is a boolean we return all fields, since this is the very first request
                 * we don't have any columns to filter by yet.
                 */
                if ($value === 'true') {

                    return $fields->filter(function (Field $field) {
                        return data_get($field->meta(), 'columnToggleVisible', true);
                    });

                }

                if ($value === 'false') {
                    return new FieldCollection();
                }

                $columns = collect(json_decode(base64_decode($value)));

                return $fields
                    ->filter(fn (Field $field) => $columns->contains($this->generateAttributeName($field)))
                    ->sortBy(fn (Field $field) => $columns->search($this->generateAttributeName($field)));

            },
        )->values();
    }

    /**
     * Returns the visible columns in the order the user has set, each item contains
     * 'attribute', 'label', and 'visible' => true.
     */
    public function visibleColumns(NovaRequest $request): \Illuminate\Support\Collection
    {
        return $this->getColumnState($request)->filter(fn (array $column) => $column['visible']);
    }

    /**
     * Returns columns that are currently hidden.
     * Each item contains 'attribute', 'label', and 'visible' => false.
     */
    public function hiddenColumns(NovaRequest $request): \Illuminate\Support\Collection
    {
        return $this->getColumnState($request)->reject(fn (array $column) => $column['visible']);
    }

    /**
     * Returns all columns (visible and hidden) with their current state.
     * Visible columns come first, in the order the user has set.
     * Each item: ['attribute' => string, 'label' => string, 'visible' => bool]
     */
    public function getColumnState(NovaRequest $request): \Illuminate\Support\Collection
    {
        $allFields = parent::indexFields($request);
        $value = $request->input('columnToggler');

        $allColumns = $allFields->map(fn (Field $field) => [
            'attribute' => $this->generateAttributeName($field),
            'label' => $field->name,
            'visible' => data_get($field->meta(), 'columnToggleVisible', true),
        ]);

        if ($value === null || $value === 'true') {
            return $allColumns->filter(fn (array $col) => $col['visible'])->values()
                ->merge($allColumns->reject(fn (array $col) => $col['visible'])->values());
        }

        if ($value === 'false') {
            return $allColumns->map(fn (array $col) => array_merge($col, ['visible' => false]))->values();
        }

        $selected = collect(json_decode(base64_decode($value)));

        $visible = $allColumns
            ->filter(fn (array $col) => $selected->contains($col['attribute']))
            ->sortBy(fn (array $col) => $selected->search($col['attribute']))
            ->map(fn (array $col) => array_merge($col, ['visible' => true]))
            ->values();

        $hidden = $allColumns
            ->reject(fn (array $col) => $selected->contains($col['attribute']))
            ->map(fn (array $col) => array_merge($col, ['visible' => false]))
            ->values();

        return $visible->merge($hidden);
    }

    private function generateAttributeName(Field $field): string
    {
        return md5(sprintf('%s-%s', $field->name, $field->attribute));
    }
}
