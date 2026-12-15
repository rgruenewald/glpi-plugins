<?php
/** Session-bound tokens and filesystem claims shared by all outbound actions. */
final class PluginTicketmailerActionstate
{
    public const TTL = 86400;

    /** Separate session namespace: reply tokens cannot create new tickets. */
    public static function replyToken(int $ticket, int $user): string
    {
        if (($_SESSION['ticketmailer_cleanup'] ?? 0) <= time()) {
            self::cleanup();
            $_SESSION['ticketmailer_cleanup'] = time() + 3600;
        }
        $token = bin2hex(random_bytes(24));
        $_SESSION['ticketmailer_replies'][$token] = [
            'token' => $token, 'tickets_id' => $ticket, 'users_id' => $user, 'expires' => time() + self::TTL,
        ];
        return $token;
    }

    public static function replyContext(string $token, int $ticket, int $user): ?array
    {
        $context = $_SESSION['ticketmailer_replies'][$token] ?? null;
        return $context && $context['users_id'] === $user && $context['tickets_id'] === $ticket
            && $context['expires'] > time() ? $context : null;
    }

    public static function directory(array $context): string
    {
        $dir = GLPI_PLUGIN_DOC_DIR . '/ticketmailer/.outbound/' . $context['token'];
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Could not create outbound context.');
        }
        return $dir;
    }

    /** Hold this lock until the request completes; session locks alone are insufficient. */
    public static function lock(array $context)
    {
        $handle = fopen(self::directory($context) . '/lock', 'c');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            throw new RuntimeException('Could not lock outbound context.');
        }
        return $handle;
    }

    public static function state(array $context): array
    {
        $path = self::directory($context) . '/state.json';
        if (!is_file($path)) {
            return ['phase'=>'open', 'tickets_id'=>0];
        }
        $state = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($state)) {
            throw new RuntimeException('Invalid outbound state.');
        }
        return $state;
    }

    public static function saveState(array $context, array $state): void
    {
        $path = self::directory($context) . '/state.json';
        $json = json_encode($state, JSON_THROW_ON_ERROR);
        if (file_put_contents($path . '.tmp', $json, LOCK_EX) !== strlen($json) || !rename($path . '.tmp', $path)) {
            throw new RuntimeException('Could not persist outbound state.');
        }
    }

    /** Delete expired temporary contexts; ticket attachments and audit records remain untouched. */
    public static function cleanup(): void
    {
        $root = GLPI_PLUGIN_DOC_DIR . '/ticketmailer/.outbound';
        foreach (glob($root . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (!preg_match('/^[a-f0-9]{48}$/D', basename($dir)) || filemtime($dir) >= time() - self::TTL) {
                continue;
            }
            $handle = fopen($dir . '/lock', 'c');
            if ($handle === false || !flock($handle, LOCK_EX | LOCK_NB)) {
                if (is_resource($handle)) { fclose($handle); }
                continue;
            }
            foreach (glob($dir . '/uploads/*') ?: [] as $file) {
                if (is_file($file) && !is_link($file)) { unlink($file); }
            }
            if (is_dir($dir . '/uploads')) { rmdir($dir . '/uploads'); }
            foreach (['state.json', 'state.json.tmp'] as $name) {
                if (is_file($dir . '/' . $name)) { unlink($dir . '/' . $name); }
            }
            unlink($dir . '/lock');
            rmdir($dir);
            flock($handle, LOCK_UN);
            fclose($handle);
        }
        foreach ($_SESSION['ticketmailer_replies'] ?? [] as $token=>$context) {
            if ($context['expires'] <= time()) { unset($_SESSION['ticketmailer_replies'][$token]); }
        }
        foreach ($_SESSION['ticketmailer_proactive'] ?? [] as $token=>$context) {
            if ($context['expires'] < time()) { unset($_SESSION['ticketmailer_proactive'][$token]); }
        }
    }
}
