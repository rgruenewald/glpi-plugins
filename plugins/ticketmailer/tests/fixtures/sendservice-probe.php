<?php
// Runs in a fresh PHP process so GLPI test doubles cannot leak between suites.
define('CREATE', 4);
define('ERROR', 1);
define('INFO', 2);
define('READ', 1);
define('UPDATE', 2);
function __(string $text, string $domain = ''): string { return $text; }
class Ticket {
    public static int $status = 1;
    public static array $updates = [];
    public static bool $allowed = true;
    public const ASSIGNED = 2;
    public const SOLVED = 5;
    public const CLOSED = 6;
    public const WAITING = 4;
    public function getField(string $name): int { return $name === 'status' ? self::$status : 42; }
    public function update(array $input): bool {
        self::$updates[] = $input;
        if (in_array($GLOBALS['argv'][1], ['status-update-failure','status-update-noop'], true)) return $GLOBALS['argv'][1] === 'status-update-noop';
        self::$status = $input['status'];
        return true;
    }
    public function getFromDB(int $id): bool { return true; }
    public function can(int $id, int $right): bool {
        return $id === 42 && ($right === READ || ($right === UPDATE && $GLOBALS['argv'][1] !== 'item-update-denied'));
    }
}
class ITILSolution {
    public static array $added = [];
    public function can(int $id, int $right, array &$input): bool {
        return $id === -1 && $right === CREATE && $GLOBALS['argv'][1] !== 'solution-denied'
            && ($GLOBALS['argv'][1] !== 'solution-revoked' || PluginTicketmailerMailer::$attempts === 0);
    }
    public function add(array $input): int {
        self::$added[] = [$input, $GLOBALS['DB']->calls];
        if ($GLOBALS['argv'][1] === 'solution-throws') throw new RuntimeException('solution failed');
        Ticket::$status = Ticket::SOLVED;
        return 12;
    }
}
class Session {
    public static function haveAccessToEntity(int $entity): bool { return $entity === 42; }
    public static array $messages = [];
    public static function getLoginUserID(): int { return 7; }
    public static function addMessageAfterRedirect(string $text, ...$args): void { self::$messages[] = $text; }
    public static function getCurrentInterface(): string { return $GLOBALS['argv'][1] === 'self-service' ? 'helpdesk' : 'central'; }
    public static function haveRight(string $name, int $right): bool {
        return $name === 'ticket' && $right === UPDATE && $GLOBALS['argv'][1] !== 'no-ticket-update';
    }
}
require __DIR__ . '/../../inc/audit.class.php';
$DB = new class {
    public array $calls = [];
    public array $timelineIds = [];
    private int $affected = 1;
    public function insert(string $table, array $row): bool {
        $this->calls[] = ['intent', $row['users_id']];
        if ($GLOBALS['argv'][1] === 'audit-throws') { throw new RuntimeException('audit unavailable'); }
        return $GLOBALS['argv'][1] !== 'audit-failure';
    }
    public function insertid(): int { return $GLOBALS['argv'][1] === 'audit-no-id' ? 0 : 8; }
    public function affectedRows(): int { return $this->affected; }
    public function update(string $table, array $row, array $where): bool {
        $phase = isset($row['status']) ? 'smtp' : 'timeline';
        $this->calls[] = [$phase, $row['status'] ?? $row['timeline_status']];
        if ($phase === 'timeline') { $this->timelineIds[] = $row['followups_id']; }
        $scenario = $GLOBALS['argv'][1];
        if ($scenario === "audit-$phase-throws") { throw new RuntimeException('audit unavailable'); }
        $this->affected = $scenario === "audit-$phase-noop" ? 0 : 1;
        return $scenario !== "audit-$phase-failure";
    }
};
class PluginTicketmailerMailer {
    public static int $attempts = 0;
    public static function send(array $payload): array {
        self::$attempts++;
        if ($GLOBALS['argv'][1] === 'status-changed-during-smtp') Ticket::$status = 5;
        if ($GLOBALS['argv'][1] === 'rights-changed-during-smtp') Ticket::$allowed = false;
        return ['status'=>($GLOBALS['argv'][1] ?? '') === 'smtp-failure' ? 'failed' : 'sent', 'error'=>null, 'msg_id'=>null];
    }
}
class PluginTicketmailerTimeline {
    public static function sanitizeHtml(string $html): string { return $html; }
    public static array $authors = [];
    public static function canChangeStatus(Ticket $ticket, int $target): bool { return Ticket::$allowed; }
    public static function validateSubmission(Ticket $ticket, int $expected, bool $waiting, bool $solved): void {
        if (($GLOBALS['argv'][1] ?? '') === 'denied-followup') throw new InvalidArgumentException('denied');
    }
    public static function recordOutbound(array $payload): array {
        self::$authors[] = $payload['users_id'];
        return ['ok'=>!in_array($GLOBALS['argv'][1], ['timeline-failure', 'document-failure'], true),
            'followups_id'=>$GLOBALS['argv'][1] === 'timeline-failure' ? null : 9, 'error'=>'timeline unavailable'];
    }
}
class PluginTicketmailerActionstate {
    public static array $phases = [];
    public static function saveState(array $context, array $state): void { self::$phases[] = $state['phase']; }
}
require __DIR__ . '/../../inc/config.class.php';
require __DIR__ . '/../../inc/recipients.class.php';
require __DIR__ . '/../../inc/submission.class.php';
require __DIR__ . '/../../inc/ticketupdate.class.php';
require __DIR__ . '/../../inc/deliveryresult.class.php';
require __DIR__ . '/../../inc/sendservice.class.php';
$bcc = in_array($argv[1], ['recipient-limit', 'too-many-recipients'], true)
    ? array_map(static fn (int $n): string => "person$n@example.test", range(1, $argv[1] === 'recipient-limit' ? 49 : 50))
    : [];
try {
    $post = ['expected_status'=>1, 'body_html'=>'<p>Example</p>'];
    if (str_contains($argv[1], 'status-') || str_contains($argv[1], 'during-smtp')) {
        $post['set_waiting'] = 1;
    }
    $post += match ($argv[1]) {
        'conflict' => ['set_waiting'=>1, 'set_solved'=>1],
        'assigned-conflict' => ['set_assigned'=>1, 'set_solved'=>1],
        'assigned' => ['set_assigned'=>1],
        'save', 'create-save' => ['reply_action'=>'save'],
        'solution', 'solution-denied', 'solution-revoked', 'solution-throws', 'solution-empty', 'timeline-failure', 'smtp-failure' => ['set_solved'=>1],
        default => [],
    };
    $submission = PluginTicketmailerSubmission::fromPost($post, in_array($argv[1], ['create', 'create-save'], true));
    $result = PluginTicketmailerSendservice::deliver(new Ticket(), $submission, ['token'=>'synthetic'], [
        'subject'=>'Example', 'to'=>$argv[1] === 'solution-empty' ? [] : ['customer@example.test'], 'cc'=>[], 'bcc'=>$bcc, 'body_html'=>'<p>Example</p>', 'body_text'=>'Example',
        'attachments'=>[], 'inline_images'=>[],
    ], false, []);
    $result->report();
} catch (PluginTicketmailerAuditException $e) {
    $result = ['audit_error'=>true, 'status'=>$e->smtpStatus];
} catch (RuntimeException | LogicException $e) { $result = ['error'=>$e->getMessage()]; }
echo json_encode(['result'=>$result, 'attempts'=>PluginTicketmailerMailer::$attempts,
    'audit'=>$DB->calls, 'timeline_ids'=>$DB->timelineIds, 'authors'=>PluginTicketmailerTimeline::$authors,
    'phases'=>PluginTicketmailerActionstate::$phases, 'updates'=>Ticket::$updates,
    'solutions'=>ITILSolution::$added, 'ticket_status'=>Ticket::$status, 'messages'=>Session::$messages], JSON_THROW_ON_ERROR);
