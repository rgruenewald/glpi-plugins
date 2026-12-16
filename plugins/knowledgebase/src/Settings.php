<?php

declare(strict_types=1);

namespace GlpiPlugin\Knowledgebase;

use Config;
use Plugin;
use RuntimeException;

final class Settings
{
    public const CONTEXT = 'plugin:knowledgebase';

    public static function get(string $key): string
    {
        $config = Config::getConfigurationValues(self::CONTEXT, ['settings']);
        $values = json_decode($config['settings'] ?? '{}', true);
        return is_string($values[$key] ?? null) ? $values[$key] : '';
    }

    public static function enabled(string $module): bool
    {
        return $module === 'knowledge' && self::get($module) === '1'
            && Plugin::isPluginActive('knowledgebase');
    }

    public static function save(array $input): void
    {
        $knowledge = ($input['knowledge'] ?? '') === '1' ? '1' : '0';
        $json = json_encode(['knowledge' => $knowledge], JSON_THROW_ON_ERROR);
        Config::setConfigurationValues(self::CONTEXT, ['settings' => $json]);
        if (self::get('knowledge') !== $knowledge) {
            throw new RuntimeException('Knowledge Base settings not saved');
        }
    }
}
