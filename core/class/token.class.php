<?php

/**
 * Session Intuis : jeton d'accès, jeton de renouvellement et échéance, chiffrés dans la configuration du plugin
 * (voir mullerintuitiv::$_encryptConfigKey).
 */
class token
{
    /**
     * Nouvelle session avec l'identifiant et le mot de passe.
     * @throws Exception
     */
    public static function getSession(): void
    {
        $login = (string) config::byKey('login', 'mullerintuitiv');
        $password = (string) config::byKey('mdp', 'mullerintuitiv');
        if ($login === '' || $password === '') {
            throw new Exception(__('Identifiant ou mot de passe Intuis manquant (configuration du plugin)', __FILE__));
        }
        self::store((new mullerintuitivApi())->getToken($login, $password));
    }

    /**
     * Jeton d'accès valide : session ouverte ou renouvelée si besoin.
     * @throws Exception
     */
    public static function getAccesToken(): string
    {
        if (config::byKey('access_token', 'mullerintuitiv') == '') {
            return self::withLock(function () {
                if (config::byKey('access_token', 'mullerintuitiv') == '') {
                    self::getSession();
                }
                return (string) config::byKey('access_token', 'mullerintuitiv');
            });
        }
        if ((int) config::byKey('expires_in', 'mullerintuitiv') <= time()) {
            return self::renewAccessToken();
        }
        return (string) config::byKey('access_token', 'mullerintuitiv');
    }

    /**
     * Renouvelle le jeton ; si le renouvellement est refusé, nouvelle session avec le mot de passe.
     * @throws Exception
     */
    public static function renewAccessToken(): string
    {
        $before = (string) config::byKey('access_token', 'mullerintuitiv');
        return self::withLock(function () use ($before) {
            // Déjà renouvelé par un autre processus pendant l'attente du verrou
            $current = (string) config::byKey('access_token', 'mullerintuitiv');
            if ($current !== '' && $current !== $before && (int) config::byKey('expires_in', 'mullerintuitiv') > time()) {
                return $current;
            }
            try {
                $refresh = (string) config::byKey('refresh_token', 'mullerintuitiv');
                if ($refresh === '') {
                    throw new Exception('pas de jeton de renouvellement');
                }
                self::store((new mullerintuitivApi())->getRefreshToken($refresh));
            } catch (Exception $e) {
                log::add('mullerintuitiv', 'debug', 'Renouvellement du jeton impossible (' . $e->getMessage() . '), nouvelle session');
                self::getSession();
            }
            return (string) config::byKey('access_token', 'mullerintuitiv');
        });
    }

    /** Oublie la session (identifiants changés). */
    public static function clear(): void
    {
        foreach (['access_token', 'refresh_token', 'expires_in'] as $key) {
            config::remove($key, 'mullerintuitiv');
        }
    }

    private static function store(array $token): void
    {
        config::save('access_token', $token['access_token'], 'mullerintuitiv');
        config::save('refresh_token', $token['refresh_token'] ?? '', 'mullerintuitiv');
        config::save('expires_in', time() + (int) ($token['expires_in'] ?? 3600) - 60, 'mullerintuitiv');
    }

    private static function withLock(callable $callback)
    {
        $lock = fopen(jeedom::getTmpFolder('mullerintuitiv') . '/token.lock', 'c');
        if ($lock !== false) {
            flock($lock, LOCK_EX);
        }
        try {
            return $callback();
        } finally {
            if ($lock !== false) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }
}
