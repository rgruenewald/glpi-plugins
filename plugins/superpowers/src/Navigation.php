<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Glpi\Plugin\Hooks;
use SavedSearch;
use Session;
use Ticket;

final class Navigation
{
    public static function register(): void
    {
        global $CFG_GLPI, $PLUGIN_HOOKS;

        if (!Session::getLoginUserID() || Session::getCurrentInterface() !== 'central' || !Ticket::canView()) {
            return;
        }

        $agent = self::agent();
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $front = rtrim($CFG_GLPI['root_doc'], '/') . '/front/';
        if (WorkspaceSettings::get('logo') === 'tickets') {
            $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['superpowers'][] = 'js/logo.js';
        }
        if (!$agent) {
            return;
        }
        if (WorkspaceSettings::enabled('navigation')) {
            $PLUGIN_HOOKS[Hooks::ADD_CSS]['superpowers'][] = 'css/navigation.css';
            $PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['superpowers'][] = 'js/navigation.js';
        }
        if ($path === $front . 'central.php' && WorkspaceSettings::get('landing') === '1') {
            $PLUGIN_HOOKS[Hooks::POST_INIT]['superpowers'] = [self::class, 'land'];
        }
    }

    private static function positiveId(mixed $value): int
    {
        if (!is_int($value) && !is_string($value)) {
            return 0;
        }
        return (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    }

    public static function agent(): bool
    {
        $profile = self::positiveId($_SESSION['glpiactiveprofile']['id'] ?? null);
        return $profile && in_array((string) $profile, array_map('trim', explode(',', WorkspaceSettings::get('agent_profiles'))), true);
    }

    public static function searches(): array
    {
        $config = json_decode(WorkspaceSettings::get('searches'), true);
        return is_array($config) ? $config : [];
    }

    // Registered only on the central landing page. Never intercept forms or deep links.
    public static function land(): void
    {
        if (Modules::enabled('mailer')) {
            plugin_superpowers_post_init();
        }
        $url = self::landingUrl();
        if ($url !== null) {
            // POST_INIT runs before the HTTP kernel can catch Html::redirect().
            header('Location: ' . $url, true, 302);
            exit;
        }
    }

    public static function landingUrl(): ?string
    {
        global $CFG_GLPI;

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || $_GET || !empty($_SESSION['ticketworkspace_landed'])) {
            return null;
        }
        $target = '/front/ticket.php';
        $id = self::positiveId(self::searches()['landing'] ?? null);
        if ($id) {
            $search = new SavedSearch();
            if ($search->can($id, READ) && $search->fields['itemtype'] === Ticket::class) {
                $target = '/front/savedsearch.php?action=load&id=' . $id;
            }
        }
        $_SESSION['ticketworkspace_landed'] = true;
        return rtrim($CFG_GLPI['root_doc'], '/') . $target;
    }

}
