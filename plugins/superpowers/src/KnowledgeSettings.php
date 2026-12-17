<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Config;
use RuntimeException;

final class KnowledgeSettings
{
    public const CONTEXT = 'plugin:superpowers';

    public static function get(string $key): string
    {
        $config = Config::getConfigurationValues(self::CONTEXT, ['knowledge']);
        $values = json_decode($config['knowledge'] ?? '{}', true);
        return is_string($values[$key] ?? null) ? $values[$key] : '';
    }

    public static function enabled(string $module): bool
    {
        return $module === 'knowledge' && self::get($module) === '1'
            && Modules::enabled('knowledge') && WorkspaceSettings::get('article_view') !== '0';
    }

    public static function save(array $input): void
    {
        $knowledge = ($input['knowledge'] ?? '') === '1' ? '1' : '0';
        $json = json_encode(['knowledge' => $knowledge], JSON_THROW_ON_ERROR);
        Config::setConfigurationValues(self::CONTEXT, ['knowledge' => $json]);
        if (self::get('knowledge') !== $knowledge) {
            throw new RuntimeException('Knowledge Base settings not saved');
        }
    }
}
