<?php

declare(strict_types=1);

namespace GlpiPlugin\Superpowers;

use Html;
use Session;

// External form owners isolate profile changes from unfinished edits in the surrounding form.
final class Audience
{
    private array $owners = [];

    public function panel(string $feature, string $title, string $depends = '', bool $inline = false): void
    {
        $this->owners[] = $feature;
        $profiles = WorkspaceSettings::profiles($feature);
        $selected = array_map('strval', WorkspaceSettings::audience($feature) ?? array_keys($profiles));
        $owner = 'sp-access-' . $feature;
        ?>
        <details class="sp-profiles <?= $inline ? 'sp-divider' : 'sp-card' ?>" data-feature="<?= $feature ?>" <?= $depends ? 'data-depends="' . $depends . '"' : '' ?>>
            <summary><i class="ti ti-chevron-right" aria-hidden="true"></i>
                <span class="me-auto fw-semibold"><?= htmlspecialchars(sprintf(__('Profiles for %s', 'superpowers'), $title)) ?></span>
                <output class="sp-chip" data-profile-count><?= count(array_intersect(array_keys($profiles), $selected)) ?> / <?= count($profiles) ?></output>
            </summary>
            <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-2">
                <?php foreach ($profiles as $id => $name): ?>
                    <div class="col">
                        <label class="form-check form-switch">
                            <input type="checkbox" role="switch" class="form-check-input" name="profiles[]" form="<?= $owner ?>"
                                value="<?= (int) $id ?>" <?= in_array((string) $id, $selected, true) ? 'checked' : '' ?>>
                            <span class="form-check-label"><?= htmlspecialchars($name) ?></span>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="submit" form="<?= $owner ?>" class="btn btn-primary mt-3" data-fallback><?= htmlspecialchars(__('Save', 'superpowers')) ?></button>
        </details>
    <?php }

    public function forms(string $action, string $revision): void
    {
        foreach ($this->owners as $feature): ?>
            <form hidden method="post" action="<?= htmlspecialchars($action) ?>" id="sp-access-<?= $feature ?>" data-autosave>
                <?= Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]) ?>
                <input type="hidden" name="revision" value="<?= htmlspecialchars($revision) ?>">
                <input type="hidden" name="feature" value="<?= $feature ?>">
                <input type="hidden" name="complete" value="1">
            </form>
        <?php endforeach;
    }
}
