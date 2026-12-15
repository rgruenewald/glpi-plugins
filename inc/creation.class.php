<?php
/** Central manual creation only. Never intercept API, collector or plugin writes. */
final class PluginTicketmailerCreation
{
    public static function key(int $entity, int $profile): string
    {
        return "creation_{$entity}_{$profile}";
    }

    public static function exclusive(?int $entity = null): bool
    {
        if (empty($_SESSION['glpiactiveprofile']['id']) || Session::getCurrentInterface() !== 'central') {
            return false;
        }
        $entity ??= (int) $_SESSION['glpiactive_entity'];
        $key = self::key($entity, (int) $_SESSION['glpiactiveprofile']['id']);
        $default = self::key($entity, 0);
        $values = Config::getConfigurationValues('plugin:ticketmailer', [$key, $default]);
        $mode = $values[$key] ?? 'inherit';
        return ($mode === 'inherit' ? ($values[$default] ?? 'standard') : $mode) === 'exclusive';
    }

    public static function profiles(): array
    {
        global $DB;
        $profiles = [0 => __('Entity default', 'ticketmailer')];
        foreach ($DB->request(['FROM' => Profile::getTable(), 'WHERE' => ['interface' => 'central'], 'ORDERBY' => 'name']) as $row) {
            $profiles[(int) $row['id']] = $row['name'];
        }
        return $profiles;
    }

    public static function save(int $entity, array $modes): void
    {
        $values = [];
        $profiles = self::profiles();
        foreach ($modes as $id => $mode) {
            if (!isset($profiles[$id]) || !in_array($mode, ['standard', 'exclusive', 'inherit'], true)
                || (!$id && $mode === 'inherit')) {
                PluginTicketmailerConfig::displayRightError();
            }
            $values[self::key($entity, (int) $id)] = $mode;
        }
        Config::setConfigurationValues('plugin:ticketmailer', $values);
        unset($_SESSION['glpimenu']);
    }

    public static function menu(array $menu): array
    {
        if (!isset($menu['helpdesk']['content']) || !self::exclusive()) {
            return $menu;
        }
        $items = &$menu['helpdesk']['content'];
        unset($items['pluginticketmailerproactive']);
        if (!PluginTicketmailerProactive::canUse((int) $_SESSION['glpiactive_entity'])) {
            unset($items['create_ticket'], $items['ticket']['links']['add']);
        } else {
            $url = PluginTicketmailerConfig::getWebDir(false) . '/front/new.php';
            if (isset($items['create_ticket'])) {
                $items['create_ticket']['page'] = $url;
            }
            if (isset($items['ticket']['links']['add'])) {
                $items['ticket']['links']['add'] = $url;
            }
        }
        // GLPI's fuzzy search reads the session copy, not the header hook result.
        $_SESSION['glpimenu']['helpdesk']['content'] = $items;
        $_SESSION['ticketmailer_creation_menu'] = true;
        return $menu;
    }

    private static function nativeController(string $controller): bool
    {
        global $CFG_GLPI;
        $path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0]);
        $path = preg_replace('~/+~', '/', $path);
        $root = rtrim($CFG_GLPI['root_doc'] ?? '', '/');
        return $path === $root . $controller || $path === $root . '/index.php' . $controller;
    }

    public static function redirect(): void
    {
        if (!empty($_SESSION['ticketmailer_creation_menu']) && !self::exclusive()) {
            unset($_SESSION['glpimenu'], $_SESSION['ticketmailer_creation_menu']);
        }
        if (self::nativeController('/ajax/fuzzysearch.php') && !empty($_SESSION['glpiactiveprofile']['id'])) {
            self::menu(Html::generateMenuSession());
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || !self::nativeController('/front/ticket.form.php')
            || (int) ($_GET['id'] ?? 0) > 0 || !empty($_GET['showglobalkanban']) || !self::exclusive()) {
            return;
        }
        try {
            Session::checkLoginUser();
        } catch (Glpi\Exception\SessionExpiredException $expired) {
            // Let GLPI's request listener handle expiry and login redirection.
            return;
        }
        if (isset($_GET['_add_fromitem']) || isset($_GET['_promoted_fup_id']) || isset($_GET['_promoted_task_id'])
            || isset($_GET['items_id']) || isset($_GET['itemtype'])) {
            Session::addMessageAfterRedirect(__('Linked creation is not supported. Create a ticket separately in Ticketmailer.', 'ticketmailer'), false, ERROR);
            header('Location: ' . Ticket::getSearchURL(), true, 302);
            exit;
        }
        // post_init precedes GLPI's RedirectException handler on both 11 and 12.
        header('Location: ' . PluginTicketmailerConfig::getWebDir() . '/front/new.php', true, 302);
        exit;
    }

    public static function guard(Ticket $ticket): void
    {
        if ((!self::nativeController('/front/ticket.form.php') && !self::nativeController('/ajax/kanban.php'))
            || !is_array($ticket->input) || empty($_SESSION['glpiactiveprofile']['id'])) {
            return;
        }
        // Target entity and active profile, never a forged template/rights payload.
        $active = (int) $_SESSION['glpiactive_entity'];
        $target = (int) ($ticket->input['entities_id'] ?? $active);
        if (!self::exclusive($active) && !self::exclusive($target)) {
            return;
        }
        // Stale native form, forged entity, or replay: no ticket and no native notification.
        $ticket->input = [];
        Session::addMessageAfterRedirect(__('Use Ticketmailer to create tickets.', 'ticketmailer'), false, ERROR);
    }
}
