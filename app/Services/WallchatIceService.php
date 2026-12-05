<?php

final class WallchatIceService
{
    public function configuration(int $userId): array
    {
        $path = getenv('APP_WALLCHAT_TURN_CONFIG_FILE') ?: __DIR__ . '/../../config/turn.local.php';
        $config = is_file($path) ? require $path : [];
        $config = is_array($config) ? $config : [];

        $iceServers = [];
        $stun = getenv('APP_WALLCHAT_STUN_URL');
        if ($stun && preg_match('/^stuns?:[^\s,]+$/D', $stun)) {
            $iceServers[] = ['urls' => $stun];
        }

        $customUrls = getenv('APP_WALLCHAT_TURN_URL');
        $urls = $customUrls ? array_map('trim', explode(',', $customUrls)) : [];
        $secret = getenv('APP_WALLCHAT_TURN_SECRET') ?: ($config['secret'] ?? '');
        $credentials = null;
        if (is_string($secret) && strlen($secret) >= 32) {
            $username = (time() + 3600) . ':' . $userId;
            $credentials = [
                'username' => $username,
                'credential' => base64_encode(hash_hmac('sha1', $username, $secret, true)),
            ];
        }
        if ($credentials && $urls && count($urls) <= 6) {
            foreach ($urls as $url) {
                if (!preg_match('/^turns?:[^\s,]+$/D', $url)) {
                    throw new RuntimeException('URL TURN tidak valid');
                }
            }
            $iceServers[] = ['urls' => $urls, ...$credentials];
        }
        return [
            'iceServers' => $iceServers,
            'sameHostTurn' => $credentials && !$customUrls && ($config['same_host'] ?? false) === true ? $credentials : null,
            'relayOnly' => $credentials !== null && getenv('APP_WALLCHAT_TURN_RELAY_ONLY') === '1',
        ];
    }
}
