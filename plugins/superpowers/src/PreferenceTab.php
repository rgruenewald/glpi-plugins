<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use CommonGLPI;
use Preference;
use Session;

final class PreferenceTab extends CommonGLPI
{
    public static function getTypeName($nb = 0): string
    {
        return __('Ticket notifications', 'superpowers');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        return $item instanceof Preference && NotificationSettings::enabled('notifications')
            && Preferences::entities((int) Session::getLoginUserID())
            ? self::createTabEntry(self::getTypeName(), 0, null, 'ti ti-bell') : '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        global $CFG_GLPI;
        if (!$item instanceof Preference || !NotificationSettings::enabled('notifications')) {
            return false;
        }
        $user = (int) Session::getLoginUserID();
        $entities = Preferences::entities($user);
        $saved = Preferences::all($user);
        $labels = [
            'notify_new' => __('New tickets and replies to unassigned tickets', 'superpowers'),
            'notify_assigned' => __('Replies to my tickets', 'superpowers'),
            'notify_assignment' => __('Assignments to me', 'superpowers'),
        ];
        $url = $CFG_GLPI['root_doc'] . '/plugins/superpowers/front/preferences.php';
        echo '<form data-sp-preferences data-discard="' . htmlescape(__('Discard unsaved changes?', 'superpowers'))
            . '" method="post" action="' . htmlescape($url) . '">';
        echo '<p>' . htmlescape(__('Changes apply to child entities unless overridden. All notifications are on by default.', 'superpowers'))
            . ' ' . htmlescape(__('Reset removes your own setting when you save.', 'superpowers')) . '</p>';
        echo '<table class="table align-middle"><thead><tr class="d-none d-lg-table-row">';
        foreach ([__('Entity', 'superpowers'), ...array_values($labels), __('Reset', 'superpowers')] as $label) {
            echo '<th scope="col" class="text-wrap">' . htmlescape($label) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($entities as $id => $name) {
            $source = Preferences::source($saved, $id);
            $effective = $source === null ? Preferences::DEFAULTS : $saved[$source];
            $origin = match (true) {
                $source === $id => __('Own setting', 'superpowers'),
                $source === null => __('Default', 'superpowers'),
                isset($entities[$source]) => sprintf(__('Inherited from %s', 'superpowers'), $entities[$source]),
                default => __('Inherited', 'superpowers'),
            };
            echo '<tr class="d-block d-lg-table-row"><th scope="row" class="d-block d-lg-table-cell text-wrap text-break">'
                . htmlescape($name) . '<small class="d-block text-secondary fw-normal">' . htmlescape($origin) . '</small></th>';
            foreach ($labels as $key => $label) {
                echo '<td class="d-block d-lg-table-cell text-lg-center"><label class="d-flex align-items-center gap-2 justify-content-lg-center p-1">'
                    . '<input class="form-check-input m-0 flex-shrink-0" type="checkbox" name="prefs[' . $id . '][' . $key . ']" value="1"'
                    . (!empty($effective[$key]) ? ' checked' : '') . ' aria-label="' . htmlescape($name . ': ' . $label) . '">'
                    . '<span class="d-lg-none">' . htmlescape($label) . '</span></label></td>';
            }
            echo $source === $id ? '<td class="d-block d-lg-table-cell">' : '<td class="d-none d-lg-table-cell">';
            if ($source === $id) {
                echo '<input type="hidden" disabled name="prefs[' . $id . '][inherit]" value="1">'
                    . '<span role="status" class="d-block fw-semibold"><span hidden>' . htmlescape(__('Reset on save', 'superpowers')) . '</span></span>'
                    . '<button type="button" class="btn btn-sm btn-outline-secondary text-wrap" data-superpowers-reset>'
                    . '<span>' . htmlescape(__('Reset', 'superpowers')) . '</span>'
                    . '<span hidden>' . htmlescape(__('Undo reset', 'superpowers')) . '</span>'
                    . '<span class="visually-hidden">: ' . htmlescape($name) . '</span></button>';
            }
            echo '<input type="hidden" name="prefs[' . $id . '][complete]" value="1"></td></tr>';
        }
        echo '</tbody></table><div class="card-footer sticky-bottom bg-body d-flex align-items-center gap-3 flex-wrap">'
            . '<button type="submit" class="btn btn-primary">'
            . htmlescape(__('Save preferences', 'superpowers')) . '</button>'
            . '<span role="status" data-unsaved hidden>' . htmlescape(__('Unsaved changes', 'superpowers')) . '</span></div></form>';
        return true;
    }
}
