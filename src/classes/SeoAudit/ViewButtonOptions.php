<?php

declare(strict_types = 1);

namespace JohannSchopplich\SeoAudit;

use Kirby\Cms\ModelWithContent;

/**
 * A field computes its props on the server, a view button does not:
 * `Kirby\Panel\Ui\Component::props()` hands custom attributes to the Panel
 * verbatim. The button therefore asks for its own props by model, and the
 * query never travels through the request.
 */
final class ViewButtonOptions
{
    private const BUTTON_NAME = 'seo-audit';

    /**
     * @return array{keyphrase: mixed, synonyms: mixed}
     */
    public static function resolve(ModelWithContent $model): array
    {
        $props = self::props($model);

        return [
            'keyphrase' => self::resolveQuery($model, $props['keyphrase'] ?? null),
            'synonyms' => self::resolveQuery($model, $props['synonyms'] ?? null)
        ];
    }

    private static function resolveQuery(ModelWithContent $model, mixed $value): mixed
    {
        return is_string($value) ? $model->toString($value) : $value;
    }

    private static function props(ModelWithContent $model): array
    {
        $buttons = $model->blueprint()->buttons();

        if (!is_array($buttons)) {
            return [];
        }

        $button = $buttons[self::BUTTON_NAME] ?? null;

        if (!is_array($button)) {
            return [];
        }

        $nestedProps = $button['props'] ?? null;

        // Mirrors `ViewButton::normalize`, which accepts props nested under
        // `props` as well as at the top level, and lets the top level win.
        return is_array($nestedProps) ? [...$nestedProps, ...$button] : $button;
    }
}
