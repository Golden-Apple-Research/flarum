<?php

declare(strict_types=1);

namespace Local\ApiDocs\Concerns;

use Flarum\Settings\SettingsRepositoryInterface;

trait ChecksEnabled
{
    protected SettingsRepositoryInterface $settings;

    protected function docsEnabled(): bool
    {
        $value = $this->settings->get('local-api-docs.enabled', true);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }

    protected function swaggerEnabled(): bool
    {
        $value = $this->settings->get('local-api-docs.swagger', true);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
    }
}
