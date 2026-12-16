<?php

declare(strict_types=1);

namespace GlpiPlugin\Agentnotifications;

use CommonGLPI;
use Preference;
use Session;

final class PreferenceTab extends CommonGLPI
{
    public static function getTypeName($nb = 0): string
    {
        return __('Ticket notifications', 'agentnotifications');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        return $item instanceof Preference && Settings::enabled('notifications')
            && Preferences::entities((int) Session::getLoginUserID())
            ? self::createTabEntry(self::getTypeName(), 0, null, 'ti ti-bell') : '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        global $CFG_GLPI;
        if (!$item instanceof Preference || !Settings::enabled('notifications')) {
            return false;
        }
        $user = (int) Session::getLoginUserID();
        $entities = Preferences::entities($user);
        $saved = Preferences::all($user);
        $labels = [
            'notify_new' => __('New tickets and replies to unassigned tickets', 'agentnotifications'),
            'notify_assigned' => __('Replies to my tickets', 'agentnotifications'),
            'notify_assignment' => __('Assignments to me', 'agentnotifications'),
        ];
        $reset = __('Restore inheritance', 'agentnotifications');
        $url = $CFG_GLPI['root_doc'] . '/plugins/agentnotifications/front/preferences.php';
        echo '<form method="post" action="' . htmlescape($url) . '">';
        echo '<p>' . htmlescape(__('Changes apply to child entities unless overridden. All notifications are on by default.', 'agentnotifications')) . '</p>';
        echo '<div class="table-responsive"><table class="table align-middle"><thead><tr>';
        foreach ([__('Entity', 'agentnotifications'), ...array_values($labels), $reset] as $label) {
            echo '<th scope="col" class="text-wrap">' . htmlescape($label) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($entities as $id => $name) {
            $effective = Preferences::effective($saved, $id);
            echo '<tr><th scope="row">' . htmlescape($name);
            if (!isset($saved[$id])) {
                echo '<small class="d-block text-muted">' . htmlescape(__('Inherited or default', 'agentnotifications')) . '</small>';
            }
            echo '</th>';
            foreach ($labels + ['inherit' => $reset] as $key => $label) {
                echo '<td>';
                if ($key !== 'inherit' || isset($saved[$id])) {
                    echo '<input class="form-check-input" type="checkbox" name="prefs[' . $id . '][' . $key . ']" value="1"'
                        . (!empty($effective[$key]) ? ' checked' : '') . ' aria-label="' . htmlescape($name . ': ' . $label) . '">';
                }
                if ($key === 'inherit') {
                    echo '<input type="hidden" name="prefs[' . $id . '][complete]" value="1">';
                }
                echo '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div><button type="submit" class="btn btn-primary">'
            . htmlescape(__('Save preferences', 'agentnotifications')) . '</button></form>';
        return true;
    }
}
