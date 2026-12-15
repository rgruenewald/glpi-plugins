<?php
/** One server-side field model for initial display, template changes and send. */
final class PluginTicketmailerTicketDetails
{
    private static ?Ticket $creating = null;

    public static function add(Ticket $ticket, array $input): int
    {
        self::$creating = $ticket;
        try {
            return (int) $ticket->add($input);
        } finally {
            self::$creating = null;
        }
    }

    // GLPI does not propagate _disablenotif to the nested status update when
    // a category or rule assigns an actor. Leave GLPI's status decision intact.
    public static function suppressAssignmentNotification(Ticket $update): void
    {
        if (PluginTicketmailerSendservice::isSolutionUpdate($update)) {
            $update->input['_disablenotif'] = true;
        }
        if (self::$creating !== null && !empty($update->input['_from_assignment'])
            && (int) self::$creating->getID() > 0
            && (int) self::$creating->getID() === (int) ($update->input['id'] ?? 0)) {
            $update->input['_disablenotif'] = true;
        }
    }

    private static function choices(string $table, string $label, array $where): array
    {
        global $DB;
        $options = [0 => '-----'];
        foreach ($DB->request(['SELECT' => ['id', $label], 'FROM' => $table, 'WHERE' => $where, 'ORDERBY' => $label]) as $row) {
            $options[(int) $row['id']] = $row[$label];
        }
        return $options;
    }

    private static function levels(string $field): array
    {
        global $CFG_GLPI;
        $options = [];
        for ($i = 1; $i <= 5; ++$i) {
            if (($CFG_GLPI[$field . '_mask'] ?? 63) & (1 << $i)) {
                $options[$i] = $field === 'urgency' ? Ticket::getUrgencyName($i) : Ticket::getImpactName($i);
            }
        }
        return $options;
    }

    public static function resolve(int $entity, array $posted, bool $submit = false, array $facts = []): array
    {
        $ticket = new Ticket();
        $defaults = Ticket::getDefaultValues($entity);
        $defaults['type'] = Entity::getUsedConfig('tickettype', $entity, '', Ticket::INCIDENT_TYPE);
        $defaults['priority'] = 0;
        $defaults['_users_id_assign'] = 0;
        $errors = [];
        $fields = [];
        $values = [];
        $types = Ticket::getTypes();
        $type = filter_var($posted['type'] ?? $defaults['type'], FILTER_VALIDATE_INT);
        if ($submit && (!$type || !isset($types[$type]))) {
            $errors[] = __('Invalid ticket details.', 'ticketmailer');
        }
        if (!$type || !isset($types[$type])) {
            $type = Ticket::INCIDENT_TYPE;
        }
        $categories = self::choices('glpi_itilcategories', 'completename',
            getEntitiesRestrictCriteria('glpi_itilcategories', '', $entity, true)
            + [($type === Ticket::INCIDENT_TYPE ? 'is_incident' : 'is_request') => 1]);
        $category = filter_var($posted['itilcategories_id'] ?? 0, FILTER_VALIDATE_INT);
        if ($category === false || !isset($categories[$category])) {
            $category = 0;
            if ($submit) {
                $errors[] = __('Invalid ticket details.', 'ticketmailer');
            }
        }
        $template = $ticket->getITILTemplateToUse(0, $type, $category, $entity);
        // Category templates are initially loaded without their type/category constraints.
        if ($template && $template->getID() > 0) {
            $template->getFromDBWithData($template->getID(), true);
        }
        $mandatory = $template->mandatory ?? [];
        $predefined = $template->predefined ?? [];
        $readonly = $template->readonly ?? [];
        $hidden = $template->hidden ?? [];
        $locked = $readonly + $hidden;
        $options = [
            'type' => [__('Type'), $types],
            'itilcategories_id' => [__('Category'), $categories],
            'requesttypes_id' => [__('Request source'), self::choices('glpi_requesttypes', 'name', ['is_active' => 1, 'is_ticketheader' => 1])],
            'urgency' => [__('Urgency'), self::levels('urgency')],
            'impact' => [__('Impact'), self::levels('impact')],
        ];
        $priorities = [0 => __('Automatic')];
        for ($i = 1; $i <= 6; ++$i) {
            $priorities[$i] = Ticket::getPriorityName($i);
        }
        $options['priority'] = [__('Priority'), $priorities];
        $can_change_priority = Session::haveRight('ticket', Ticket::CHANGEPRIORITY);
        if (!$can_change_priority) {
            $locked['priority'] = true;
        }
        $options['locations_id'] = [__('Location'), self::choices('glpi_locations', 'completename',
            getEntitiesRestrictCriteria('glpi_locations', '', $entity, true))];
        if (Session::haveRight('ticket', Ticket::ASSIGN)) {
            $users = [0 => '-----'];
            foreach (User::getSqlSearchResult(false, 'own_ticket', $entity) as $row) {
                $users[(int) $row['id']] = formatUserName($row['id'], $row['name'], $row['realname'], $row['firstname'], false);
            }
            $options['_users_id_assign'] = [__('Technician'), $users];
        }
        $open = false;
        // Never let a template replace the authored message or recipient mapping.
        $fixed = array_flip(['name', 'content', '_users_id_requester', '_users_id_observer', 'status', 'entities_id']);
        $blocked = (bool) (array_diff_key($mandatory, $options, $fixed)
            || array_diff_key($predefined, $options)
            || array_intersect_key($readonly + $hidden, $fixed));
        foreach ($options as $key => [$label, $choices]) {
            $default = $predefined[$key] ?? $defaults[$key] ?? 0;
            // GLPI recalculates priority without the priority-change right.
            if ($key === 'priority' && !$can_change_priority) {
                $default = 0;
            }
            if (is_array($default) && count($default) === 1) {
                $default = reset($default);
            }
            $isLocked = isset($locked[$key]);
            $raw = $isLocked ? $default : ($posted[$key] ?? $default);
            $value = filter_var($raw, FILTER_VALIDATE_INT);
            $valid = $value !== false && isset($choices[$value]);
            if (!$valid) {
                if ($isLocked || isset($predefined[$key]) && !isset($posted[$key])) {
                    $blocked = true;
                } elseif ($submit) {
                    $errors[] = $label . ': ' . __('Invalid ticket details.', 'ticketmailer');
                }
                $value = is_numeric($default) && isset($choices[(int) $default]) ? (int) $default : 0;
            }
            if ($submit && $isLocked && array_key_exists($key, $posted)) {
                $errors[] = $label . ': ' . __('Invalid ticket details.', 'ticketmailer');
            }
            $required = isset($mandatory[$key]) && $key !== 'priority';
            if ($required && !$value) {
                $open = true;
                if ($isLocked) {
                    $blocked = true;
                } elseif ($submit) {
                    $errors[] = $label . ': ' . __('Required field', 'ticketmailer');
                }
            }
            $values[$key] = $value;
            if (!isset($hidden[$key])) {
                $fields[$key] = compact('label', 'choices', 'value', 'required') + [
                    'locked' => $isLocked,
                    'edited' => !$isLocked && $valid && isset($posted[$key])
                        && (!$submit || (string) $value !== (string) $default),
                ];
            }
        }
        // Never validate against a different template than GLPI will use on add.
        if ($values['type'] !== $type || $values['itilcategories_id'] !== $category) {
            $effective = $ticket->getITILTemplateToUse(0, $values['type'], $values['itilcategories_id'], $entity);
            if ($effective->getID() !== $template->getID()) {
                $blocked = true;
            }
        }
        if (!$can_change_priority || !$values['priority']) {
            $values['priority'] = Ticket::computePriority($values['urgency'], $values['impact']);
            if (!$can_change_priority && isset($fields['priority'])) {
                $fields['priority']['value'] = $values['priority'];
            }
        }
        if ($submit && array_diff_key($posted, $options)) {
            $errors[] = __('Invalid ticket details.', 'ticketmailer');
        }
        if ($submit && isset($mandatory['_users_id_observer']) && empty($facts['cc'])) {
            $open = true;
            $errors[] = __('CC', 'ticketmailer') . ': ' . __('Required field', 'ticketmailer');
        }
        if ($blocked) {
            $errors[] = __('This ticket template requires fields that Ticketmailer cannot apply.', 'ticketmailer');
        }
        if ($template && $template->getID() > 0) {
            $values[Ticket::getTemplateFormFieldName()] = $template->getID();
        }
        return compact('fields', 'values', 'errors', 'open', 'blocked', 'readonly', 'predefined');
    }

    public static function apply(Ticket $ticket, array $input, array $details): array
    {
        $values = $details['values'];
        $user = $values['_users_id_assign'] ?? 0;
        unset($values['_users_id_assign']);
        if ($user) {
            $input['_actors']['assign'][] = ['itemtype' => 'User', 'items_id' => $user, 'use_notification' => 1];
            // GLPI otherwise assigns this status in a nested update without
            // notification suppression. Choose the final status before add.
            $input['status'] = Ticket::ASSIGNED;
        }
        $input += $values;
        if (method_exists($ticket, 'enforceReadonlyFields')) {
            return $ticket->enforceReadonlyFields($input, true);
        }
        // GLPI 11.0.0/1: use the effective template resolved on POST. Match
        // GLPI 11.0.2 add semantics, including fields without a predefined value.
        $defaults = $details['predefined'] + $ticket->fields;
        foreach ($details['readonly'] as $key => $_) {
            if (array_key_exists($key, $defaults)) {
                $input[$key] = $defaults[$key];
            } else {
                unset($input[$key]);
            }
        }
        return $input;
    }
}
