<?php

declare(strict_types=1);

namespace GlpiPlugin\Agentnotifications;

use CommonITILActor;
use Entity;
use Glpi\Plugin\Hooks;
use ITILFollowup;
use NotificationEventMailing;
use NotificationMailing;
use NotificationSetting;
use NotificationTargetTicket;
use Notification_NotificationTemplate;
use Plugin;
use Preference;
use Profile;
use Session;
use Ticket;
use Ticket_User;
use User;

final class Notifications
{
    // GLPI suppresses each individual actor notification during updateActors().
    // Only accept those inserts for users requested by a notifying ticket update.
    private static array $pending = [];
    private static ?\WeakMap $silentUpdates = null;
    private static ?\WeakMap $notifying = null;

    public static function register(): void
    {
        global $PLUGIN_HOOKS;
        Plugin::registerClass(PreferenceTab::class, ['addtabon' => [Preference::class]]);
        $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['agentnotifications'][User::class] = [Preferences::class, 'purgeUser'];
        $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['agentnotifications'][Entity::class] = [Preferences::class, 'purgeEntity'];
        $PLUGIN_HOOKS[Hooks::PRE_ITEM_UPDATE]['agentnotifications'][Ticket::class] = [self::class, 'beforeUpdate'];
        $PLUGIN_HOOKS[Hooks::POST_PREPAREUPDATE]['agentnotifications'][Ticket::class] = [self::class, 'prepare'];
        $PLUGIN_HOOKS[Hooks::PRE_ITEM_ADD]['agentnotifications'][Ticket_User::class] = [self::class, 'beforeActor'];
        foreach ([Ticket::class, Ticket_User::class, ITILFollowup::class] as $type) {
            $PLUGIN_HOOKS[Hooks::ITEM_ADD]['agentnotifications'][$type] = [self::class, 'added'];
        }
    }

    public static function install(): void
    {
        Preferences::install();
    }

    public static function uninstall(): void
    {
        global $DB;
        $DB->dropTable(Preferences::TABLE, true);
    }

    public static function beforeUpdate(Ticket $ticket): void
    {
        // GLPI adds this actor inside prepareInputForUpdate, before prepare().
        // Pass the suppression on the nested input itself, not via global state.
        // Ticket::prepareInputForUpdate sets this flag for content uploads;
        // CommonITILObject may then drop it for ASSIGN-only profiles.
        $input = $ticket->input;
        $silent = isset($input['_disablenotif'])
            || (isset($input['content']) && (isset($input['_filename']) || isset($input['_content'])));
        self::$silentUpdates ??= new \WeakMap();
        self::$silentUpdates[$ticket] = $silent;
        if ($silent && is_array($input['_itil_assign'] ?? null)) {
            $ticket->input['_itil_assign']['_agentnotifications_silent'] = true;
        }
        if (isset($ticket->input['_itil_assign'])) {
            unset(self::$pending[(int) $ticket->getID()]);
        }
    }

    public static function prepare(Ticket $ticket): void
    {
        $input = $ticket->input;
        $silent = self::$silentUpdates[$ticket] ?? false;
        if (self::$silentUpdates !== null) {
            unset(self::$silentUpdates[$ticket]);
        }
        if (!isset($input['_users_id_assign']) && !isset($input['_additional_assigns'])) {
            return; // Nested status or time tracking update between actor inserts.
        }
        $id = (int) $ticket->getID();
        unset(self::$pending[$id]);
        if ($silent || isset($input['_disablenotif'])) {
            return;
        }
        foreach (array_merge((array) ($input['_users_id_assign'] ?? []), (array) ($input['_additional_assigns'] ?? [])) as $actor) {
            $user = (int) (is_array($actor) ? ($actor['users_id'] ?? 0) : $actor);
            if ($user > 0) {
                self::$pending[$id][$user] = true;
            }
        }
    }

    public static function beforeActor(Ticket_User $item): void
    {
        // Bind to this insert before GLPI updates ticket timing/status. Those
        // nested updates run before ITEM_ADD and must not consume this choice.
        self::$notifying ??= new \WeakMap();
        unset(self::$notifying[$item]);
        $input = $item->input;
        $id = (int) ($input['tickets_id'] ?? 0);
        $user = (int) ($input['users_id'] ?? 0);
        if ((int) ($input['type'] ?? 0) === CommonITILActor::ASSIGN && !empty($input['_from_object'])
            && isset($input['items_id'], self::$pending[$id][$user])) {
            self::$notifying[$item] = true;
            unset(self::$pending[$id][$user]);
        }
    }

    public static function added(Ticket|Ticket_User|ITILFollowup $item): void
    {
        global $CFG_GLPI;
        if (empty($CFG_GLPI['use_notifications']) || empty($CFG_GLPI['notifications_mailing'])
            || !Settings::enabled('notifications')) {
            return;
        }
        $fields = $item->fields;
        $actor = (int) ($_SESSION['mailcollector_user'] ?? Session::getLoginUserID());
        if ($item instanceof Ticket_User) {
            $id = (int) $fields['tickets_id'];
            $user = (int) $fields['users_id'];
            if ((int) $fields['type'] !== CommonITILActor::ASSIGN || $user <= 0) {
                return;
            }
            $nested = isset(self::$notifying[$item]);
            unset(self::$notifying[$item]);
            if (isset($item->input['_agentnotifications_silent'])
                || (!$nested && isset($item->input['_disablenotif'])) || $actor === $user
                || !$fields['use_notification']) {
                return;
            }
            $ticket = new Ticket();
            if ($ticket->getFromDB($id)) {
                self::notify($ticket, 'assign_user', 'notify_assignment', [$user], $actor);
            }
            return;
        }
        if (isset($item->input['_disablenotif'])) {
            return;
        }
        if ($item instanceof Ticket) {
            self::notify($item, 'new', 'notify_new', [], (int) $fields['users_id_recipient'] ?: $actor);
            return;
        }
        $ticket = new Ticket();
        if ($fields['itemtype'] !== Ticket::class || $fields['is_private'] || !$ticket->getFromDB($fields['items_id'])) {
            return;
        }
        $entity = (int) $ticket->fields['entities_id'];
        $author = (int) $fields['users_id'];
        if ($author > 0 && (Profile::haveUserRight($author, 'ticket', UPDATE, $entity)
            || self::hasAgentProfile($author, $entity))) {
            return;
        }
        $assigned = [];
        foreach ($ticket->getUsers(CommonITILActor::ASSIGN) as $assignment) {
            $id = (int) $assignment['users_id'];
            if ($id > 0) {
                $assigned[$id] = $assignment['use_notification'] ? $id : 0;
            }
        }
        self::notify($ticket, 'add_followup', $assigned ? 'notify_assigned' : 'notify_new', $assigned, $author);
    }

    private static function hasAgentProfile(int $user, int $entity): bool
    {
        global $DB;
        $profiles = Preferences::profiles();
        return $profiles && $DB->request([
            'FROM' => 'glpi_profiles_users',
            'WHERE' => ['users_id' => $user, 'profiles_id' => $profiles]
                + getEntitiesRestrictCriteria('glpi_profiles_users', 'entities_id', $entity, true),
            'LIMIT' => 1,
        ])->count() > 0;
    }

    private static function notify(Ticket $ticket, string $event, string $switch, array $assigned, int $actor): void
    {
        $profiles = Preferences::profiles();
        if (!$profiles || $ticket->isDeleted()) {
            return;
        }
        $entity = (int) $ticket->fields['entities_id'];
        // A fresh target belongs exclusively to this event. Never filter a shared GLPI target.
        $target = new NotificationTargetTicket($entity, 'agentnotifications_' . $event, $ticket);
        $target->setMode(Notification_NotificationTemplate::MODE_MAIL)->setEvent(NotificationEventMailing::class);
        $target->setAllowResponse(true);
        if ($assigned) {
            foreach ($assigned as $id) {
                $user = new User();
                if ($id > 0 && $user->getFromDB($id)) {
                    $target->addToRecipientsList(['users_id' => $id, 'language' => $user->fields['language'] ?? '']);
                }
            }
        } else {
            foreach ($profiles as $profile) {
                $target->addForProfile($profile);
            }
        }
        $sender = $target->getSender();
        $reply = $target->getReplyTo();
        $url = rtrim($target->getUrlBase(), '/') . '/front/ticket.form.php?id=' . (int) $ticket->getID();
        $labels = [];
        foreach ($target->target as $recipient) {
            $user = (int) ($recipient['users_id'] ?? 0);
            if ($user <= 0 || $user === $actor || ($assigned && !in_array($user, $assigned, true))
                || empty($recipient['email']) || !Preferences::effective(Preferences::all($user), $entity)[$switch]) {
                continue;
            }
            $language = $recipient['language'];
            $labels[$language] ??= self::label($event, $language);
            $subject = $target->getSubjectPrefix() . $labels[$language];
            (new NotificationMailing())->sendNotification([
                '_itemtype' => Ticket::class, '_items_id' => (int) $ticket->getID(),
                '_notificationtemplates_id' => 0, '_entities_id' => $entity,
                'event' => 'agentnotifications_' . $event, 'messageid' => $target->getMessageID(),
                'from' => $sender['email'], 'fromname' => $sender['name'] ?? '',
                'replyto' => $reply['email'], 'replytoname' => $reply['name'] ?? '',
                'to' => $recipient['email'], 'toname' => $recipient['username'],
                'subject' => $subject, 'content_text' => $subject . "\n\n" . $url,
                'attach_documents' => NotificationSetting::ATTACH_NO_DOCUMENT,
            ]);
        }
    }

    private static function label(string $event, string $language): string
    {
        global $TRANSLATE;
        $previous = $TRANSLATE->getLocale();
        try {
            Plugin::loadLang('agentnotifications', $language);
            $TRANSLATE->setLocale($language);
            return match ($event) {
                'new' => __('New ticket', 'agentnotifications'),
                'assign_user' => __('Ticket assigned to you', 'agentnotifications'),
                'add_followup' => __('New reply to a ticket', 'agentnotifications'),
            };
        } finally {
            $TRANSLATE->setLocale($previous);
        }
    }
}
