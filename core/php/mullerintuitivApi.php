<?php

/**
 * API du cloud Intuis (Muller Intuitiv), construite sur celle de Netatmo.
 * Chaque réponse est contrôlée ; un jeton expiré ou refusé est renouvelé une fois automatiquement.
 */
class mullerintuitivApi
{
    protected const URL = 'https://app.muller-intuitiv.net';
    protected const CLIENT_ID = 'NTllNjA0OTQ4ZmUyODNmZDRkYzdlMzU1';
    protected const CLIENT_SECRET = 'ckFlV3U4WTNZcVhFUHFSSjRCcEZ6Rkc5OE1SWHBDY3o=';
    const TIMEOUT = 20;
    public const MODE = [
        'HOME' => 'home',
        'HG' => 'hg',
        'OFF' => 'off',
        'ABSENT' => 'away'
    ];

    /** Adresse de l'API ; ne change que pour les tests (configuration cachée « apiurl »). */
    public static function url(): string
    {
        $url = (string) config::byKey('apiurl', 'mullerintuitiv', '');
        return $url !== '' ? rtrim($url, '/') : self::URL;
    }

    /**
     * @throws Exception
     */
    public function getToken(string $username, string $password)
    {
        return $this->oauth([
            'client_id' => base64_decode(self::CLIENT_ID),
            'user_prefix' => 'muller',
            'client_secret' => base64_decode(self::CLIENT_SECRET),
            'grant_type' => 'password',
            'scope' => 'read_muller write_muller',
            'password' => $password,
            'username' => $username
        ]);
    }

    /**
     * @throws Exception
     */
    public function getRefreshToken(string $refresh_token)
    {
        return $this->oauth([
            'client_id' => base64_decode(self::CLIENT_ID),
            'client_secret' => base64_decode(self::CLIENT_SECRET),
            'grant_type' => 'refresh_token',
            'refresh_token' => $refresh_token
        ]);
    }

    /**
     * @throws Exception
     */
    public function getHomes(string $token)
    {
        return $this->request('/api/homesdata', $token);
    }

    /**
     * @throws Exception
     */
    public function setModeHome(string $modehome, string $token, string $homeid): string
    {
        return json_encode($this->request('/api/setthermmode', $token, ['mode' => $modehome, 'home_id' => $homeid]));
    }

    /**
     * @throws Exception
     */
    public function setSwitchHomeSchedule(string $scheduleid, string $token, string $homeid): string
    {
        return json_encode($this->request('/api/switchhomeschedule', $token, ['schedule_id' => $scheduleid, 'home_id' => $homeid]));
    }

    /**
     * @throws Exception
     */
    public function getConfigHome(string $token, string $homeid)
    {
        return $this->request('/syncapi/v1/getconfigs', $token, ['home_id' => $homeid]);
    }

    /**
     * @throws Exception
     */
    public function getRooms(string $token, string $homeid)
    {
        return $this->request('/syncapi/v1/homestatus', $token, ['home_id' => $homeid]);
    }

    /**
     * @throws Exception
     */
    public function setRoomTemperature(string $roomid, float $roomtemp, string $token, int $thermsetpointendtime, string $homeid): string
    {
        return json_encode($this->request('/syncapi/v1/setstate', $token, ['home' => [
            'rooms' => [[
                'therm_setpoint_mode' => 'manual',
                'therm_setpoint_temperature' => $roomtemp,
                'id' => $roomid,
                'therm_setpoint_end_time' => $thermsetpointendtime
            ]],
            'id' => $homeid
        ]]));
    }

    /**
     * @throws Exception
     */
    public function setRoomMode(string $roomid, string $token, string $thermsetpointmode, string $homeid): string
    {
        return json_encode($this->request('/syncapi/v1/setstate', $token, ['home' => [
            'rooms' => [['therm_setpoint_mode' => $thermsetpointmode, 'id' => $roomid]],
            'id' => $homeid
        ]]));
    }

    /**
     * @throws Exception
     */
    public function setRoomWindows(string $roomid, bool $windows, string $token, string $homeid): string
    {
        return json_encode($this->request('/syncapi/v1/setstate', $token, ['home' => [
            'rooms' => [['open_window' => $windows, 'id' => $roomid]],
            'id' => $homeid
        ]]));
    }

    /**
     * @throws Exception
     */
    public function getRoomMeasure(string $roomid, string $token, string $dateend, string $datebegin, string $scale, string $bridge, string $homeid)
    {
        return $this->request('/api/gethomemeasure', $token, [
            'date_end' => $dateend,
            'date_begin' => $datebegin,
            'scale' => $scale,
            'home' => [
                'rooms' => [['type' => 'sum_energy_elec_heating', 'id' => $roomid, 'bridge' => $bridge]],
                'id' => $homeid
            ]
        ]);
    }

    /**
     * Consommation de plusieurs pièces en un seul appel : $rooms = [[id, bridge], ...].
     * @throws Exception
     */
    public function getRoomsMeasure(array $rooms, string $token, int $dateend, int $datebegin, string $scale, string $homeid)
    {
        $list = [];
        foreach ($rooms as $room) {
            $list[] = ['type' => 'sum_energy_elec_heating', 'id' => $room[0], 'bridge' => $room[1]];
        }
        return $this->request('/api/gethomemeasure', $token, [
            'date_end' => $dateend,
            'date_begin' => $datebegin,
            'scale' => $scale,
            'home' => ['rooms' => $list, 'id' => $homeid]
        ]);
    }

    /**
     * @throws Exception
     */
    public function getHomeMeasure(string $modulesid, string $token, string $dateend, string $datebegin, string $scale, string $homeid)
    {
        return $this->request('/api/gethomemeasure', $token, [
            'date_end' => $dateend,
            'date_begin' => $datebegin,
            'scale' => $scale,
            'home' => [
                'modules' => [['type' => 'sum_energy_elec_heating', 'id' => $modulesid]],
                'id' => $homeid
            ]
        ]);
    }

    /** Demande de jeton (connexion ou renouvellement). */
    private function oauth(array $fields): array
    {
        list($code, $json) = $this->send('/oauth2/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query($fields), true);
        if (!is_array($json) || !isset($json['access_token'])) {
            $reason = is_array($json) && isset($json['error']) && is_string($json['error']) ? $json['error'] : 'HTTP ' . $code;
            if ($reason === 'invalid_grant') {
                throw new Exception(__('Identifiant ou mot de passe Intuis refusé', __FILE__), 401);
            }
            throw new Exception(__('Connexion au cloud Intuis impossible', __FILE__) . ' (' . $reason . ')', 401);
        }
        return $json;
    }

    /**
     * Appel authentifié. Jeton expiré ou refusé (codes 2 et 3 de l'API) : renouvelé, puis un seul nouvel essai.
     * @throws Exception
     */
    private function request(string $path, string $token, ?array $body = null): array
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            list($code, $json) = $this->send($path, ['Content-Type: application/json', 'Authorization: Bearer ' . $token], $body === null ? '' : json_encode($body), $body !== null);
            $error = is_array($json) && isset($json['error']) && is_array($json['error']) ? $json['error'] : null;
            if ($error !== null && in_array((int) ($error['code'] ?? 0), [2, 3], true) && $attempt == 0) {
                $token = token::renewAccessToken();
                continue;
            }
            if ($error !== null) {
                throw new Exception(__('Intuis a refusé la demande', __FILE__) . ' : ' . (is_string($error['message'] ?? null) ? $error['message'] : 'code ' . ($error['code'] ?? '?')));
            }
            if ($code < 200 || $code >= 300) {
                throw new Exception(__('Erreur du cloud Intuis', __FILE__) . ' (HTTP ' . $code . ')');
            }
            if (!is_array($json)) {
                throw new Exception(__('Réponse illisible du cloud Intuis', __FILE__));
            }
            return $json;
        }
        throw new Exception(__('Session Intuis refusée', __FILE__));
    }

    /** Retourne [code HTTP, JSON décodé ou null]. GET sans corps (lecture des maisons), POST sinon. */
    private function send(string $path, array $headers, string $body, bool $post): array
    {
        $curl = curl_init(self::url() . $path);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($post) {
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($raw === false) {
            throw new Exception(__('Cloud Intuis injoignable', __FILE__) . ' : ' . $error);
        }
        return [$code, json_decode((string) $raw, true)];
    }
}
